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
    private const OTP_SESSION_KEY = 'ptms_login_otp';
    private const OTP_LIFETIME = 300;

    public function registerForm(): ResponseInterface
    {
        return $this->guestForm('register');
    }

    public function loginForm(): ResponseInterface
    {
        return $this->guestForm('login');
    }

    public function otpForm(): ResponseInterface
    {
        if (AccountSession::current() !== null) {
            return redirect()->to(site_url('dashboard'))->noCache();
        }

        return $this->pendingOtp() === null ? $this->expiredOtp() : $this->otpPage();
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
            'password' => UserModel::PASSWORD_RULE,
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
                Transaction::run(static function (BaseConnection $database) use ($users, $name, $firstName, $lastName, $username, $email, $passwordHash): void {
                    $id = $users->insert([
                        'name' => $name,
                        'first_name' => $firstName,
                        'last_name' => $lastName,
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
        if (AccountSession::current() !== null) {
            return redirect()->to(site_url('dashboard'))->noCache();
        }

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
            $users->builder()->where('id', $account['id'])->where('password_hash', $account['password_hash'])
                ->update(['password_hash' => password_hash($password, PASSWORD_ARGON2ID)]);
        }

        $this->discardPendingOtp();

        return $this->finishLogin((int) $account['id'], (int) $account['session_version']);
    }

    public function verifyOtp(): ResponseInterface
    {
        $pending = $this->pendingOtp();
        if ($pending === null) {
            return $this->expiredOtp();
        }

        $limits = new RateLimitModel();
        if (!$limits->take('login-otp-attempt:' . $pending['digest'], 5, self::OTP_LIFETIME)) {
            $this->discardPendingOtp();

            return redirect()->to(site_url('login'), 303)->with('error', 'Too many attempts. Sign in again for a new code.');
        }

        $code = $this->input('otp');
        if (!preg_match('/\A[0-9]{6}\z/', $code) || !hash_equals($pending['digest'], hash_hmac('sha256', $code, $pending['key']))) {
            return $this->otpPage(['otp' => 'Enter the six-digit code from your email.'], 422);
        }

        return $this->finishLogin($pending['id'], $pending['version'], $pending['digest']);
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
            'password' => UserModel::PASSWORD_RULE,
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
            (new ActivityModel())->record($id, ActivityModel::PASSWORD_RESET, 'account', $id, 'Reset the account password');

            return true;
        });
        if (!$changed) {
            return $this->form('reset-password', [], ['token' => 'This reset code is invalid or expired.'], 422);
        }
        $this->discardPendingOtp();
        if (AccountSession::current() !== null) {
            AccountSession::end();
            return redirect()->to(site_url('login'), 303)->deleteCookie(config('Session')->cookieName)->noCache();
        }

        return $this->nextPage('login', 'Password updated. Sign in with your new password.');
    }

    private function sendLoginOtp(array $account, array $values): ResponseInterface
    {
        $id = (int) $account['id'];
        if (!(new RateLimitModel())->take('login-otp-email:' . $id, 5, 900)) {
            return $this->limited('login', $values);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $key = random_bytes(32);
        $digest = hash_hmac('sha256', $code, $key);
        $expires = time() + self::OTP_LIFETIME;
        $version = (int) $account['session_version'];
        $users = new UserModel();
        $issued = Transaction::run(static function () use ($users, $id, $version, $digest, $expires): ?bool {
            if (!$users->issueLoginOtp($id, $version, $digest, $expires)) {
                return null;
            }

            (new ActivityModel())->record($id, ActivityModel::SIGN_IN_CHALLENGED, 'account', $id, 'Requested a sign-in code');

            return true;
        });
        if ($issued === null) {
            return $this->form('login', $values, ['login' => 'Your sign-in changed. Sign in again.'], 409);
        }

        $message = "Your PTMS sign-in code is {$code}.\n\nThe code expires in five minutes.";
        if (!(new Notifications())->send($account['email'], 'Your PTMS sign-in code', $message)) {
            $users->discardLoginOtp($id, $digest);

            return $this->form('login', $values, ['login' => 'PTMS could not send your sign-in code. Try again or contact your administrator.'], 503);
        }

        $session = session();
        $session->regenerate(true);
        $session->set(self::OTP_SESSION_KEY, compact('id', 'version', 'digest', 'key', 'expires'));

        return redirect()->to(site_url('verify-otp'), 303)->noCache();
    }

    private function finishLogin(int $id, int $version, ?string $digest = null): ResponseInterface
    {
        $ip = UserModel::normalizeIp($this->request->getIPAddress());
        $login = Transaction::run(static function () use ($id, $version, $digest, $ip): array|false|null {
            $users = new UserModel();
            $current = $users->forLoginUpdate($id);
            $now = time();
            $day = date('Y-m-d', $now);
            if ($current === null || (int) $current['session_version'] !== $version) {
                return null;
            }
            $activity = new ActivityModel();
            $otpEnabled = (string) ($current['2FA'] ?? '') !== '0';
            if ($digest === null && $otpEnabled) {
                $sameIpToday = $ip !== null && $ip === UserModel::latestLoginIp($current)
                    && substr((string) ($current['ip_created'] ?? ''), 0, 10) === $day;
                $last = $sameIpToday ? $activity->latestLoginEvent($id) : null;
                if (($last['action'] ?? null) !== ActivityModel::VERIFIED_SIGN_IN
                    || substr($last['created_at'], 0, 10) !== $day) {
                    return ['account' => $current, 'needsOtp' => true];
                }
            }
            if ($digest !== null && ($current['otp_expires'] === null
                || $current['otp_expires'] <= date('Y-m-d H:i:s', $now)
                || !hash_equals((string) $current['generated_otp'], $digest))) {
                return null;
            }
            if (!$users->recordLogin($current, $ip, $digest !== null, $now)) {
                return false;
            }
            $action = $otpEnabled && $ip !== null ? ActivityModel::VERIFIED_SIGN_IN : ActivityModel::SIGNED_IN;
            $activity->record($id, $action, 'account', $id, 'Signed in', $now);

            return ['account' => $current, 'needsOtp' => false];
        });
        if ($login === null) {
            return $digest !== null
                ? $this->expiredOtp()
                : redirect()->to(site_url('login'), 303)->with('error', 'Your sign-in changed. Sign in again.');
        }

        $account = $login['account'];
        if ($login['needsOtp']) {
            return $this->sendLoginOtp($account, ['email' => $account['email']]);
        }

        session()->remove(self::OTP_SESSION_KEY);
        AccountSession::start($account);

        return redirect()->to(site_url('dashboard'), 303)->noCache();
    }

    private function pendingOtp(): ?array
    {
        $pending = session()->get(self::OTP_SESSION_KEY);

        return is_array($pending) && $pending['expires'] > time() ? $pending : null;
    }

    private function discardPendingOtp(): void
    {
        $session = session();
        $pending = $session->get(self::OTP_SESSION_KEY);
        $session->remove(self::OTP_SESSION_KEY);
        if (is_array($pending)) {
            (new UserModel())->discardLoginOtp($pending['id'], $pending['digest']);
        }
    }

    private function expiredOtp(): ResponseInterface
    {
        $this->discardPendingOtp();

        return redirect()->to(site_url('login'), 303)->with('error', 'This code is no longer active. Sign in again for a new code.');
    }

    private function otpPage(array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->page('auth/otp', ['title' => 'Verify your sign-in', 'errors' => $errors], $status);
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
