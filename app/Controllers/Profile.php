<?php

namespace App\Controllers;

use App\Libraries\AccountSession;
use App\Libraries\ProfilePhoto;
use App\Libraries\Transaction;
use App\Models\ActivityModel;
use App\Models\RateLimitModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;

class Profile extends BaseController
{
    private const CURRENT_PASSWORD = ['label' => 'Current password', 'rules' => 'required|max_length[512]'];

    public function index(): ResponseInterface
    {
        return $this->settings();
    }

    public function password(): ResponseInterface
    {
        return AccountSession::passwordChangeRequired()
            ? $this->settings('password')
            : redirect()->to(site_url('profile') . '#profile-password-form')->noCache();
    }

    public function photo(): ResponseInterface
    {
        return ProfilePhoto::response($this->response, (new UserModel())->profilePhoto((int) $this->account()['id']));
    }

    public function updatePhoto(): ResponseInterface
    {
        $file = $this->request->getFile('profile_photo');
        if ($file === null || !$file->isValid() || !ProfilePhoto::validSize($file->getSize())) {
            return $this->settings('photo', ['photo' => 'Choose one photo between 50 KB and 1 MB.'], null, 422);
        }
        $contents = file_get_contents($file->getTempName());
        $mime = $contents === false ? null : ProfilePhoto::mimeType($contents);
        if ($mime === null) {
            return $this->settings('photo', ['photo' => 'Choose a valid JPEG, PNG, or WebP image up to 16 megapixels.'], null, 422);
        }

        $account = $this->account();
        $id = (int) $account['id'];
        $updated = Transaction::run(static function (BaseConnection $database) use ($account, $id, $contents, $mime): ?bool {
            $users = new UserModel($database);
            $current = $users->forLoginUpdate($id);
            if ($current === null || (int) $current['session_version'] !== (int) $account['session_version']) {
                return null;
            }

            return $users->saveProfilePhoto($id, $contents, $mime, date('Y-m-d H:i:s'));
        });

        return $updated === null
            ? redirect()->to(site_url('login'), 303)->with('error', 'Sign in again to update your photo.')
            : $this->nextPage('profile', 'Profile photo updated.');
    }

    public function updateEmail(): ResponseInterface
    {
        $email = mb_strtolower($this->input('email'));
        $errors = $this->validationErrors(['email' => $email], [
            'email' => ['label' => 'Email address', 'rules' => 'required|valid_email|max_length[254]'],
        ]);
        if ($errors !== []) {
            return $this->settings('email', $errors, $email, 422);
        }

        return $this->change('email', $email);
    }

    public function updatePassword(): ResponseInterface
    {
        $currentPassword = $this->input('current_password', false);
        $password = $this->input('password', false);
        $errors = $this->validationErrors([
            'current_password' => $currentPassword,
            'password' => $password,
            'confirmation' => $this->input('confirmation', false),
        ], [
            'current_password' => self::CURRENT_PASSWORD,
            'password' => ['label' => 'New password', 'rules' => UserModel::PASSWORD_RULE],
            'confirmation' => ['label' => 'Confirm new password', 'rules' => 'required|matches[password]'],
        ]);
        if (!isset($errors['password'])) {
            $errors = array_merge($errors, UserModel::passwordRequirementErrors($password));
        }
        if ($errors !== []) {
            return $this->settings('password', $errors, null, 422);
        }

        return $this->change('password', $password, $currentPassword);
    }

    private function settingsAccount(?string $section): ?array
    {
        return AccountSession::current() ?? ($section === 'password' ? AccountSession::pendingRenewal() : null);
    }

    private function change(string $section, string $value, ?string $currentPassword = null): ResponseInterface
    {
        $account = $this->settingsAccount($section);
        if ($account === null) {
            return redirect()->to(site_url('login'), 303)->with('error', 'Sign in again to update your account.');
        }
        $required = $section === 'password' && AccountSession::passwordChangeRequired();
        $id = (int) $account['id'];
        $email = $section === 'email' ? $value : null;
        if ($currentPassword !== null) {
            if (!(new RateLimitModel())->take('profile-verification:' . $id, 10, 900)) {
                return $this->settings($section, ['limit' => 'Too many attempts. Try again in 15 minutes.'], $email, 429)
                    ->setHeader('Retry-After', '900');
            }
            if (strlen($currentPassword) > 512 || !password_verify($currentPassword, $account['password_hash'])) {
                return $this->settings($section, ['current_password' => 'The current password is incorrect.'], $email, 422);
            }
            if ($value === $currentPassword) {
                return $this->settings($section, ['password' => 'The new password must be different from your current password.'], $email, 422);
            }
        }
        if ($email === $account['email']) {
            return redirect()->to(site_url('profile'), 303);
        }

        $users = new UserModel();

        $changes = $email === null ? [
            'password_hash' => password_hash($value, PASSWORD_ARGON2ID),
            'last_password_reset' => date('Y-m-d H:i:s'),
        ] : ['email' => $email];
        $changes += UserModel::authenticationResetFields((int) $account['session_version']);
        [$action, $description] = match (true) {
            $required => [ActivityModel::PASSWORD_RENEWED, 'Updated expired password'],
            $email === null => [ActivityModel::PASSWORD_CHANGED, 'Changed account password'],
            default => [ActivityModel::EMAIL_CHANGED, 'Changed account email'],
        };
        $updated = Transaction::run(static function (BaseConnection $database) use ($users, $account, $changes, $id, $action, $description): ?array {
            $current = $users->forLoginUpdate($id);
            if (
                $current === null || (int) $current['status'] !== UserModel::ACTIVE
                || (int) $current['session_version'] !== (int) $account['session_version']
                || $current['password_hash'] !== $account['password_hash']
                || ($action === ActivityModel::PASSWORD_RENEWED && !AccountSession::passwordExpired($current))
            ) {
                return null;
            }
            // Model::update() advances updated_at for email edits. Passwords have their own timestamp.
            $saved = isset($changes['password_hash'])
                ? $users->builder()->where('id', $id)->update($changes)
                : $users->update($id, $changes);
            if (!$saved) {
                throw new DatabaseException('Unable to update account details.', (int) $database->error()['code']);
            }
            (new ActivityModel())->record($id, $action, 'account', $id, $description);

            return array_replace($current, $changes);
        });

        if ($updated === null) {
            AccountSession::clearAccess();
            return redirect()->to(site_url('login'), 303)->with('error', 'Sign in again to update your account.');
        }

        if ($required) {
            AccountSession::clearAccess();

            return $this->nextPage('login', 'Password updated. Sign in with your username and new password. We’ll then email you a verification code.');
        }
        AccountSession::start($updated);

        return $this->nextPage('profile', $email === null ? 'Password updated.' : 'Email address updated.');
    }

    private function settings(?string $section = null, array $errors = [], ?string $email = null, int $status = 200): ResponseInterface
    {
        $account = $this->settingsAccount($section);
        if ($account === null) {
            return redirect()->to(site_url('login'), 303)->with('error', 'Sign in again to update your account.');
        }
        if (AccountSession::passwordChangeRequired()) {
            return $this->page('auth/password_required', [
                'title' => 'Change your password',
                'account' => null,
                'username' => $account['username'],
                'passwordAge' => AccountSession::passwordAgeDays($account),
                'passwordErrors' => $errors,
            ], $status);
        }

        return $this->page('profile', [
            'title' => 'Profile',
            'section' => 'profile',
            'account' => $account,
            'passwordExpiresAt' => AccountSession::passwordExpiresAt(),
            'email' => $email ?? $account['email'],
            'photoErrors' => $section === 'photo' ? $errors : [],
            'emailErrors' => $section === 'email' ? $errors : [],
            'passwordErrors' => $section === 'password' ? $errors : [],
        ], $status);
    }
}
