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
    private const PASSWORD_PATTERNS = [
        'Use no spaces or other whitespace.' => '^(?!.*\p{White_Space})',
        'Include an uppercase letter (A–Z).' => '[A-Z]',
        'Include a lowercase letter (a–z).' => '[a-z]',
        'Include a number (0–9).' => '[0-9]',
        'Include a symbol such as !, @, or #.' => '[\p{P}\p{S}]',
    ];

    public function index(): ResponseInterface
    {
        return $this->settings();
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
            foreach (self::PASSWORD_PATTERNS as $message => $pattern) {
                if (preg_match('/' . $pattern . '/us', $password) !== 1) {
                    $errors[] = $message;
                }
            }
        }
        if ($errors !== []) {
            return $this->settings('password', $errors, null, 422);
        }

        return $this->change('password', $password, $currentPassword);
    }

    private function change(string $section, string $value, ?string $currentPassword = null): ResponseInterface
    {
        $account = $this->account();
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

        $changes = $email === null ? ['password_hash' => password_hash($value, PASSWORD_ARGON2ID)] : ['email' => $email];
        $changes += [
            'session_version' => (int) $account['session_version'] + 1,
            'reset_hash' => null,
            'reset_expires_at' => null,
            'generated_otp' => null,
            'otp_expires' => null,
        ];
        $action = $email === null ? ActivityModel::PASSWORD_CHANGED : ActivityModel::EMAIL_CHANGED;
        $description = $email === null ? 'Changed account password' : 'Changed account email';
        try {
            $updated = Transaction::run(static function (BaseConnection $database) use ($users, $account, $changes, $id, $action, $description): ?array {
                $current = $users->forLoginUpdate($id);
                if (
                    $current === null || (int) $current['session_version'] !== (int) $account['session_version']
                    || $current['password_hash'] !== $account['password_hash']
                ) {
                    return null;
                }
                if (!$users->update($id, $changes)) {
                    throw new DatabaseException('Unable to update account details.', (int) $database->error()['code']);
                }
                (new ActivityModel())->record($id, $action, 'account', $id, $description);

                return array_replace($current, $changes);
            });
        } catch (DatabaseException $exception) {
            throw $exception;
        }

        if ($updated === null) {
            return redirect()->to(site_url('login'), 303)->with('error', 'Sign in again to update your account.');
        }

        AccountSession::start($updated);

        return $this->nextPage('profile', $email === null ? 'Password updated.' : 'Email address updated.');
    }

    private function settings(?string $section = null, array $errors = [], ?string $email = null, int $status = 200): ResponseInterface
    {
        $account = $this->account();

        return $this->page('profile', [
            'title' => 'Profile',
            'section' => 'profile',
            'account' => $account,
            'email' => $email ?? $account['email'],
            'photoErrors' => $section === 'photo' ? $errors : [],
            'emailErrors' => $section === 'email' ? $errors : [],
            'passwordErrors' => $section === 'password' ? $errors : [],
            'passwordPatterns' => self::PASSWORD_PATTERNS,
        ], $status);
    }
}
