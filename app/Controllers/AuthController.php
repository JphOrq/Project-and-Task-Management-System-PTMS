<?php

namespace App\Controllers;

use App\Libraries\AccountSession;
use App\Libraries\Notifications;
use App\Libraries\Transaction;
use App\Libraries\Username;
use App\Models\ActivityModel;
use App\Models\RateLimitModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;

class AuthController extends BaseController
{
    private const PASSWORD_RULE = 'required|min_length[12]|max_length[128]';

    public function registerForm(): ResponseInterface
    {
        return $this->guestForm('register');
    }

    public function loginForm(): ResponseInterface
    {
        return $this->guestForm('login');
    }

    public function forgotForm(): ResponseInterface
    {
        return $this->guestForm('forgot-password');
    }

    public function resetForm(): ResponseInterface
    {
        return $this->form('reset-password');
    }

    public function register(): ResponseInterface
    {
        $firstName = $this->input('first_name');
        $lastName = $this->input('last_name');
        $name = $firstName . ' ' . $lastName;
        $email = mb_strtolower($this->input('email'));
        $password = $this->input('password', false);
        $values = ['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email];
        if (!$this->allowed('register', 10)) {
            return $this->limited('register', $values);
        }

        $errors = $this->validationErrors($values + [
            'name' => $name,
            'password' => $password,
            'confirmation' => $this->input('confirmation', false),
        ], [
            'first_name' => ['label' => 'First name', 'rules' => 'required|max_length[100]'],
            'last_name' => ['label' => 'Last name', 'rules' => 'required|max_length[100]'],
            'name' => ['label' => 'Combined name', 'rules' => 'max_length[100]'],
            'email' => 'required|valid_email|max_length[254]',
            'password' => self::PASSWORD_RULE,
            'confirmation' => 'required|matches[password]',
        ]);
        if ($errors !== []) {
            return $this->form('register', $values, $errors, 422);
        }

        $users = new UserModel();
        if ($users->byEmail($email) !== null) {
            return $this->form('register', $values, ['email' => 'An account is already registered for this email.'], 422);
        }

        $base = Username::base($firstName, $lastName);
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
        while (true) {
            $username = $users->availableUsername($base);
            try {
                Transaction::run(static function (BaseConnection $database) use ($users, $name, $username, $email, $passwordHash): void {
                    $id = $users->insert([
                        'name' => $name,
                        'username' => $username,
                        'email' => $email,
                        'password_hash' => $passwordHash,
                    ]);
                    if ($id === false) {
                        throw new DatabaseException('Unable to register account.', (int) $database->error()['code']);
                    }
                    (new ActivityModel())->record((int) $id, 'registered', 'account', (int) $id, 'Registered an account');
                });
                break;
            } catch (DatabaseException $exception) {
                if ((int) $exception->getCode() !== 1062) {
                    throw $exception;
                }
                if ($users->byEmail($email) !== null) {
                    return $this->form('register', $values, ['email' => 'An account is already registered for this email.'], 422);
                }
                // Retry only when another registration claimed this username.
                if ($users->where('username', $username)->first() === null) {
                    throw $exception;
                }
            }
        }

        return $this->nextPage('login', "Account created. Your username is {$username}. Sign in with your email.");
    }

    public function login(): ResponseInterface
    {
        $email = mb_strtolower($this->input('email'));
        $password = $this->input('password', false);
        $values = ['email' => $email];
        if (!$this->allowed('login', 30, $email, 5)) {
            return $this->limited('login', $values);
        }

        $users = new UserModel();
        $account = strlen($email) <= 254 && strlen($password) <= 512 ? $users->byEmail($email) : null;
        if ($account === null) {
            password_hash(random_bytes(16), PASSWORD_ARGON2ID);
        }
        if ($account === null || !password_verify($password, $account['password_hash'])) {
            return $this->form('login', $values, ['login' => 'The email or password is incorrect.'], 422);
        }

        if (password_needs_rehash($account['password_hash'], PASSWORD_ARGON2ID)) {
            $users->where('password_hash', $account['password_hash'])
                ->update($account['id'], ['password_hash' => password_hash($password, PASSWORD_ARGON2ID)]);
        }

        (new ActivityModel())->record((int) $account['id'], 'signed_in', 'account', (int) $account['id'], 'Signed in');
        AccountSession::start($account);

        return redirect()->to(site_url('dashboard'), 303)->noCache();
    }

    public function logout(): ResponseInterface
    {
        $id = (int) $this->account()['id'];
        (new ActivityModel())->record($id, 'signed_out', 'account', $id, 'Signed out');
        AccountSession::end();

        return redirect()->to(site_url('login'), 303)->deleteCookie(config('Session')->cookieName)->noCache();
    }

    public function forgot(): ResponseInterface
    {
        $email = mb_strtolower($this->input('email'));
        if (!$this->allowed('password-reset-email', 12, $email, 3)) {
            return $this->limited('forgot-password', ['email' => $email]);
        }
        $errors = $this->validationErrors(['email' => $email], ['email' => 'required|valid_email|max_length[254]']);
        if ($errors !== []) {
            return $this->form('forgot-password', ['email' => $email], $errors, 422);
        }

        $users = new UserModel();
        $account = $users->byEmail($email);
        if ($account !== null) {
            $id = (int) $account['id'];
            $token = bin2hex(random_bytes(32));
            $hash = hash('sha256', $token);
            $users->update($id, ['reset_hash' => $hash, 'reset_expires_at' => date('Y-m-d H:i:s', time() + 1800)]);
            $url = rtrim(config('App')->baseURL, '/') . '/reset-password#token=' . $token;
            $message = "Open this link to reset your PTMS password:\n{$url}\n\nReset code: {$token}\n\nThe code expires in 30 minutes.";
            if (!(new Notifications())->send($email, 'Reset your PTMS password', $message)) {
                $users->invalidateReset($id, $hash);
            }
        }

        return $this->nextPage('forgot-password', 'If that email is registered, you’ll receive password reset instructions.');
    }

    public function reset(): ResponseInterface
    {
        if (!$this->allowed('password-reset', 20)) {
            return $this->limited('reset-password');
        }

        $token = $this->input('token');
        $password = $this->input('password', false);
        $errors = $this->validationErrors([
            'token' => $token,
            'password' => $password,
            'confirmation' => $this->input('confirmation', false),
        ], [
            'token' => 'required|regex_match[/\A[a-f0-9]{64}\z/]',
            'password' => self::PASSWORD_RULE,
            'confirmation' => 'required|matches[password]',
        ]);
        if ($errors !== []) {
            return $this->form('reset-password', [], $errors, 422);
        }

        $users = new UserModel();
        $hash = hash('sha256', $token);
        $account = $users->resetAccount($hash);
        $changed = $account !== null && Transaction::run(static function () use ($users, $account, $hash, $password): ?bool {
            $id = (int) $account['id'];
            if (!$users->consumeReset($id, $hash, password_hash($password, PASSWORD_ARGON2ID))) {
                return null;
            }
            (new ActivityModel())->record($id, 'password_reset', 'account', $id, 'Reset the account password');

            return true;
        });
        if (!$changed) {
            return $this->form('reset-password', [], ['token' => 'This reset code is invalid or expired.'], 422);
        }
        if (AccountSession::current() !== null) {
            AccountSession::end();
            return redirect()->to(site_url('login'), 303)->deleteCookie(config('Session')->cookieName)->noCache();
        }

        return $this->nextPage('login', 'Password updated. Sign in with your new password.');
    }

    private function allowed(string $action, int $perIp, string $email = '', int $perEmail = 0): bool
    {
        $limits = new RateLimitModel();
        $ip = $this->request->getIPAddress();
        if (!$limits->take("{$action}:ip:{$ip}", $perIp, 900)) {
            return false;
        }

        return $perEmail === 0 || $limits->take("{$action}:account:{$ip}:" . substr($email, 0, 254), $perEmail, 900);
    }

    private function limited(string $mode, array $values = []): ResponseInterface
    {
        return $this->form($mode, $values, ['limit' => 'Too many attempts. Try again in 15 minutes.'], 429)
            ->setHeader('Retry-After', '900');
    }

    private function guestForm(string $mode): ResponseInterface
    {
        return AccountSession::current() === null
            ? $this->form($mode)
            : redirect()->to(site_url('dashboard'))->noCache();
    }

    private function form(string $mode, array $values = [], array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->page('auth/form', compact('mode', 'values', 'errors') + [
            'title' => match ($mode) {
                'register' => 'Create your account',
                'forgot-password' => 'Recover your account',
                'reset-password' => 'Set a new password',
                default => 'Sign in to PTMS',
            },
        ], $status);
    }
}
