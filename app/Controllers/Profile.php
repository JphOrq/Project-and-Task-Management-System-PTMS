<?php

namespace App\Controllers;

use App\Libraries\AccountSession;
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

    public function updateEmail(): ResponseInterface
    {
        $email = mb_strtolower($this->input('email'));
        $currentPassword = $this->input('current_password', false);
        $errors = $this->validationErrors(['email' => $email, 'current_password' => $currentPassword], [
            'email' => ['label' => 'Email address', 'rules' => 'required|valid_email|max_length[254]'],
            'current_password' => self::CURRENT_PASSWORD,
        ]);
        if ($errors !== []) {
            return $this->settings('email', $errors, $email, 422);
        }

        return $this->change('email', $email, $currentPassword);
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
        if ($errors !== []) {
            return $this->settings('password', $errors, null, 422);
        }

        return $this->change('password', $password, $currentPassword);
    }

    private function change(string $section, string $value, string $currentPassword): ResponseInterface
    {
        $account = $this->account();
        $id = (int) $account['id'];
        $email = $section === 'email' ? $value : null;
        if (!(new RateLimitModel())->take('profile-verification:' . $id, 10, 900)) {
            return $this->settings($section, ['limit' => 'Too many attempts. Try again in 15 minutes.'], $email, 429)
                ->setHeader('Retry-After', '900');
        }
        if (strlen($currentPassword) > 512 || !password_verify($currentPassword, $account['password_hash'])) {
            return $this->settings($section, ['current_password' => 'The current password is incorrect.'], $email, 422);
        }
        if ($email === $account['email']) {
            return redirect()->to(site_url('profile'), 303);
        }

        $users = new UserModel();
        if ($email !== null && $users->where('id !=', $id)->byEmail($email) !== null) {
            return $this->emailUnavailable($email);
        }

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
            if ($email === null || (int) $exception->getCode() !== 1062) {
                throw $exception;
            }

            return $this->emailUnavailable($email);
        }

        if ($updated === null) {
            return redirect()->to(site_url('login'), 303)->with('error', 'Sign in again to update your account.');
        }

        AccountSession::start($updated);

        return $this->nextPage('profile', $email === null ? 'Password updated.' : 'Email address updated.');
    }

    private function emailUnavailable(string $email): ResponseInterface
    {
        return $this->settings('email', ['email' => 'This email address is already used by another account.'], $email, 422);
    }

    private function settings(?string $section = null, array $errors = [], ?string $email = null, int $status = 200): ResponseInterface
    {
        $account = $this->account();
        $name = preg_split('/\s+/u', trim($account['name']), 2, PREG_SPLIT_NO_EMPTY) ?: [];

        return $this->page('profile', [
            'title' => 'Profile',
            'section' => 'profile',
            'account' => $account,
            'firstName' => $account['first_name'] ?? $name[0] ?? '',
            'lastName' => $account['last_name'] ?? $name[1] ?? '—',
            'email' => $email ?? $account['email'],
            'emailErrors' => $section === 'email' ? $errors : [],
            'passwordErrors' => $section === 'password' ? $errors : [],
        ], $status);
    }
}
