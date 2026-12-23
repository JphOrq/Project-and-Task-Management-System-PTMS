<?php

namespace App\Controllers;

use App\Libraries\AccountSession;
use App\Libraries\Notifications;
use App\Libraries\Transaction;
use App\Libraries\Username;
use App\Models\ActivityModel;
use App\Models\RateLimitModel;
use App\Models\UserModel;
use CodeIgniter\Config\Factories;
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
        $firstName = trim($this->input('first_name'));
        $lastName = trim($this->input('last_name'));
        $name = trim($firstName . ' ' . $lastName);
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
            'first_name' => ['label' => 'First name(s)', 'rules' => 'required|max_length[100]'],
            'last_name' => ['label' => 'Last name', 'rules' => 'required|max_length[100]'],
            'name' => ['label' => 'Full name', 'rules' => 'max_length[100]'],
            'email' => 'required|valid_email|max_length[254]',
            'password' => UserModel::PASSWORD_RULE,
            'confirmation' => 'required|matches[password]',
        ]);
        if (!isset($errors['password'])) {
            $errors = array_merge($errors, UserModel::passwordRequirementErrors($password));
        }
        if ($errors !== []) {
            return $this->form('register', $values, $errors, 422);
        }

        $users = new UserModel();
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
        $base = Username::base($firstName, $lastName);
        while (true) {
            $username = $users->availableUsername($base);
            try {
                Transaction::run(static function (BaseConnection $database) use ($users, $name, $username, $email, $passwordHash): void {
                    $id = $users->insert([
                        'name' => $name,
                        'username' => $username,
                        'email' => $email,
                        'password_hash' => $passwordHash,
                        'last_password_reset' => date('Y-m-d H:i:s'),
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
                if ($users->byUsername($username) === null) {
                    throw $exception;
                }
                // Retry with the next available numeric suffix.
            }
        }

        return $this->nextPage('login', "Account created. Your username is {$username}. Sign in with your username.");
    }

    public function login(): ResponseInterface
    {
        if (AccountSession::current() !== null) {
            return redirect()->to(site_url('dashboard'))->noCache();
        }

        $username = mb_strtolower(trim($this->input('username')));
        $password = $this->input('password', false);
        $values = ['username' => $username];
        if (!$this->allowed('login', 30, $username, 5)) {
            return $this->limited('login', $values);
        }

        $users = new UserModel();
        $account = strlen($username) <= 64 && strlen($password) <= 512
            ? $users->byUsername($username)
            : null;
        if ($account === null) {
            password_hash(random_bytes(16), PASSWORD_ARGON2ID);
        }
        if ($account === null || !password_verify($password, $account['password_hash'])) {
            return $this->form('login', $values, ['login' => 'The username or password is incorrect.'], 422);
        }
        if ((int) $account['status'] !== UserModel::ACTIVE) {
            return $this->form('login', $values, ['login' => 'Your account is inactive. Contact an administrator.'], 403);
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
        if ((int) $pending['expires'] <= time()) {
            return $this->otpPage(['otp' => 'This verification code has expired. Resend a new OTP.'], 410);
        }

        $code = $this->input('otp');
        if (!preg_match('/\A[0-9]{6}\z/', $code) || !hash_equals($pending['digest'], hash_hmac('sha256', $code, $pending['key']))) {
            $attempts = (int) ($pending['attempts'] ?? 0) + 1;
            $pending['attempts'] = $attempts;
            if ($attempts >= 3) {
                $this->discardPendingOtp();

                return redirect()->to(site_url('login'), 303)
                    ->with('error', 'Too many wrong OTP attempts. Sign in again to request a new code.');
            }
            session()->set(self::OTP_SESSION_KEY, $pending);
            $remaining = 3 - $attempts;
            return $this->otpPage([
                'otp' => "The verification code is incorrect. {$remaining} attempt" . ($remaining === 1 ? '' : 's') . ' remaining.',
            ], 422);
        }

        return $this->finishLogin($pending['id'], $pending['version'], $pending['digest']);
    }

    public function resendOtp(): ResponseInterface
    {
        $pending = $this->pendingOtp();
        if ($pending === null) {
            return redirect()->to(site_url('login'), 303)->with('error', 'There is no active sign-in verification.');
        }

        $account = (new UserModel())->accountRecord($pending['id']);
        if ($account === null || (int) $account['status'] !== UserModel::ACTIVE || (int) $account['session_version'] !== $pending['version']) {
            return $this->expiredOtp();
        }
        if (AccountSession::passwordExpired($account)) {
            return $this->requirePasswordChange($account);
        }

        $now = time();
        $resendAt = (int) ($pending['resend_at'] ?? 0);
        if ($resendAt > $now) {
            $remaining = $resendAt - $now;
            return $this->otpPage(['otp' => "Please wait {$remaining} seconds before resending the OTP."], 429);
        }

        return $this->sendLoginOtp($account, ['username' => $account['username']]);
    }

    public function logout(): ResponseInterface
    {
        $account = AccountSession::current();
        $destination = $this->input('recover') === '1' ? 'forgot-password' : 'login';
        if ($account !== null) {
            $id = (int) $account['id'];
            (new ActivityModel())->record($id, 'signed_out', 'account', $id, 'Signed out');
        }
        AccountSession::end();

        return redirect()->to(site_url($destination), 303)->deleteCookie(config('Session')->cookieName)->noCache();
    }

    public function forgot(): ResponseInterface
    {
        $username = mb_strtolower(trim($this->input('username')));
        $email = mb_strtolower($this->input('email'));
        $values = ['username' => $username, 'email' => $email];
        if (!$this->allowed('password-reset-email', 12, $username . ':' . $email, 3)) {
            return $this->limited('forgot-password', $values);
        }
        $errors = $this->validationErrors($values, [
            'username' => ['label' => 'Username', 'rules' => 'required|max_length[64]'],
            'email' => ['label' => 'Email address', 'rules' => 'required|valid_email|max_length[254]'],
        ]);
        if ($errors !== []) {
            return $this->form('forgot-password', $values, $errors, 422);
        }

        $users = new UserModel();
        $account = $users->byUsernameAndEmail($username, $email);
        if ($account === null) {
            return $this->form(
                'forgot-password',
                $values,
                ['account' => 'The username and email address do not match an account.'],
                422,
            );
        }

        $id = (int) $account['id'];
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $message = 'If that email is registered, you’ll receive password reset instructions.';
        if (!$users->issuePasswordReset($id, (int) $account['session_version'], $hash, time() + 1800)) {
            return $this->nextPage('forgot-password', $message);
        }
        $url = rtrim(config('App')->baseURL, '/') . '/reset-password#token=' . $token;
        $username = htmlspecialchars((string) $account['username'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $htmlMessage = <<<HTML
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0;padding:24px;background:#f4f7fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e5e7eb;">
        <tr>
            <td style="padding:28px 32px;background:#173b63;color:#ffffff;">
                <div style="font-size:13px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;">PTMS Security</div>
                <h1 style="margin:8px 0 0;font-size:24px;line-height:1.25;">Password Reset</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:32px;">
                <p style="margin:0 0 16px;font-size:16px;">Dear <strong>{$username}</strong>,</p>
                <p style="margin:0 0 22px;font-size:15px;line-height:1.65;">We received a request to reset the password for your <strong>PTMS</strong> account. Use the secure button below to create a new password.</p>
                <table role="presentation" cellspacing="0" cellpadding="0" style="margin:0 auto 24px;">
                    <tr>
                        <td align="center" style="border-radius:8px;background:#173b63;">
                            <a href="{$url}" style="display:inline-block;padding:14px 24px;color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none;border-radius:8px;">Reset my password</a>
                        </td>
                    </tr>
                </table>
                <p style="margin:0 0 10px;font-size:14px;line-height:1.65;color:#4b5563;">You can also use this reset code:</p>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td align="center" style="padding:18px 12px;background:#eef5ff;border:1px solid #cbdcf5;border-radius:10px;">
                            <div style="font-size:18px;font-weight:bold;line-height:1.5;letter-spacing:1px;color:#173b63;word-break:break-all;">{$token}</div>
                        </td>
                    </tr>
                </table>
                <p style="margin:22px 0 8px;font-size:15px;line-height:1.65;">This reset link and code will expire in <strong>30 minutes</strong>. Do not share them with anyone.</p>
                <p style="margin:0;font-size:14px;line-height:1.65;color:#4b5563;">If you did not request a password reset, please ignore this email or report the activity to your system administrator immediately.</p>
            </td>
        </tr>
        <tr>
            <td style="padding:22px 32px;background:#f8fafc;border-top:1px solid #e5e7eb;">
                <p style="margin:0 0 4px;font-size:14px;">At your service,</p>
                <p style="margin:0 0 16px;font-size:14px;"><strong>PTMS Administrator</strong></p>
                <p style="margin:0;font-size:12px;line-height:1.6;color:#6b7280;">
                    This is a system-generated email. Please do not reply.<br>
                    Copyright &copy; 2026 PTMS. All rights reserved.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
        $plainMessage = "PTMS Password Reset\n\nDear {$account['username']},\n\nWe received a request to reset the password for your PTMS account.\n\nReset link: {$url}\n\nReset code: {$token}\n\nThis reset link and code expire in 30 minutes. Do not share them with anyone.\n\nIf you did not request a password reset, please ignore this email or report the activity to your system administrator immediately.\n\nAt your service,\nPTMS Administrator\n\nThis is a system-generated email. Please do not reply.\n\nCopyright 2026 PTMS. All rights reserved.";
        if (!(new Notifications())->sendHtml($email, 'Reset your PTMS password', $htmlMessage, $plainMessage)) {
            $users->invalidateReset($id, $hash);
        }

        return $this->nextPage('forgot-password', $message);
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
        if (!isset($errors['password'])) {
            $errors = array_merge($errors, UserModel::passwordRequirementErrors($password));
        }
        if ($errors !== []) {
            return $this->form('reset-password', [], $errors, 422);
        }

        $users = new UserModel();
        $hash = hash('sha256', $token);
        $account = $users->resetAccount($hash);
        if ($account !== null && password_verify($password, $account['password_hash'])) {
            return $this->form('reset-password', [], [
                'password' => 'Choose a different password and re-enter the reset code from your email.',
            ], 422);
        }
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
        AccountSession::clearAccess();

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

        $username = htmlspecialchars((string) $account['username'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $htmlMessage = <<<HTML
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0;padding:24px;background:#f4f7fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e5e7eb;">
        <tr>
            <td style="padding:28px 32px;background:#173b63;color:#ffffff;">
                <div style="font-size:13px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;">PTMS Security</div>
                <h1 style="margin:8px 0 0;font-size:24px;line-height:1.25;">Login Verification</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:32px;">
                <p style="margin:0 0 16px;font-size:16px;">Dear <strong>{$username}</strong>,</p>
                <p style="margin:0 0 22px;font-size:15px;line-height:1.65;">Please use the One-Time Password (OTP) below to complete your <strong>PTMS</strong> sign-in:</p>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td align="center" style="padding:22px;background:#eef5ff;border:1px solid #cbdcf5;border-radius:10px;">
                            <div style="font-size:34px;font-weight:bold;letter-spacing:10px;line-height:1;color:#173b63;">{$code}</div>
                        </td>
                    </tr>
                </table>
                <p style="margin:22px 0 8px;font-size:15px;line-height:1.65;">This code will expire in <strong>5 minutes</strong>. Do not share this code with anyone for security reasons.</p>
                <p style="margin:0;font-size:14px;line-height:1.65;color:#4b5563;">If you did not request this OTP, please report the activity to your system administrator immediately.</p>
            </td>
        </tr>
        <tr>
            <td style="padding:22px 32px;background:#f8fafc;border-top:1px solid #e5e7eb;">
                <p style="margin:0 0 4px;font-size:14px;">At your service,</p>
                <p style="margin:0 0 16px;font-size:14px;"><strong>PTMS Administrator</strong></p>
                <p style="margin:0;font-size:12px;line-height:1.6;color:#6b7280;">
                    This is a system-generated email. Please do not reply.<br>
                    Copyright &copy; 2026 PTMS. All rights reserved.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
        $plainMessage = "PTMS Login Verification\n\nDear {$account['username']},\n\nPlease use the One-Time Password (OTP) below to complete your PTMS sign-in:\n\n{$code}\n\nThis code will expire in 5 minutes. Do not share this code with anyone for security reasons.\n\nIf you did not request this OTP, please report the activity to your system administrator immediately.\n\nAt your service,\nPTMS Administrator\n\nThis is a system-generated email. Please do not reply.\n\nCopyright 2026 PTMS. All rights reserved.";
        if (!Factories::get('libraries', Notifications::class)->sendHtml($account['email'], 'PTMS Login Verification', $htmlMessage, $plainMessage)) {
            $users->discardLoginOtp($id, $digest);

            return $this->form('login', $values, ['login' => 'PTMS could not send your sign-in code. Try again or contact your administrator.'], 503);
        }

        AccountSession::clearAccess();
        session()->set(self::OTP_SESSION_KEY, [
            'id' => $id,
            'version' => $version,
            'digest' => $digest,
            'key' => $key,
            'expires' => $expires,
            'attempts' => 0,
            'resend_at' => time() + 60,
        ]);

        return redirect()->to(site_url('verify-otp'), 303)->noCache();
    }

    private function requirePasswordChange(array $account): ResponseInterface
    {
        $this->discardPendingOtp();
        AccountSession::beginRenewal($account);

        return redirect()->to(site_url('profile/password'), 303)->noCache();
    }

    private function finishLogin(int $id, int $version, ?string $digest = null): ResponseInterface
    {
        $ip = UserModel::normalizeIp($this->request->getIPAddress());
        $login = Transaction::run(static function () use ($id, $version, $digest, $ip): array|false|null {
            $users = new UserModel();
            $current = $users->forLoginUpdate($id);
            $now = time();
            $day = date('Y-m-d', $now);
            if ($current === null || (int) $current['status'] !== UserModel::ACTIVE || (int) $current['session_version'] !== $version) {
                return null;
            }
            if (
                $digest !== null && ($current['otp_expires'] === null
                    || $current['otp_expires'] <= date('Y-m-d H:i:s', $now)
                    || !hash_equals((string) $current['generated_otp'], $digest))
            ) {
                return null;
            }
            if (AccountSession::passwordExpired($current)) {
                return ['account' => $current, 'step' => 'renew'];
            }
            $activity = new ActivityModel();
            $otpEnabled = (string) ($current['2FA'] ?? '') !== '0';
            if ($digest === null && $activity->renewalOtpRequired($id)) {
                return ['account' => $current, 'step' => 'otp'];
            }
            if ($digest === null && $otpEnabled) {
                $sameIpToday = $ip !== null && $ip === UserModel::latestLoginIp($current)
                    && substr((string) ($current['ip_created'] ?? ''), 0, 10) === $day;
                $last = $sameIpToday ? $activity->latestLoginEvent($id) : null;
                if (($last['action'] ?? null) !== ActivityModel::VERIFIED_SIGN_IN
                    || substr($last['created_at'], 0, 10) !== $day) {
                    return ['account' => $current, 'step' => 'otp'];
                }
            }
            if (!$users->recordLogin($current, $ip, $digest !== null, $now)) {
                return false;
            }
            $verified = $digest !== null || ($otpEnabled && $ip !== null);
            $action = $verified ? ActivityModel::VERIFIED_SIGN_IN : ActivityModel::SIGNED_IN;
            $activity->record($id, $action, 'account', $id, 'Signed in', $now);

            return ['account' => $current, 'step' => 'complete'];
        });
        if ($login === null) {
            return $digest !== null
                ? $this->expiredOtp()
                : redirect()->to(site_url('login'), 303)->with('error', 'Your sign-in changed. Sign in again.');
        }

        $account = $login['account'];
        if ($login['step'] === 'renew') {
            return $this->requirePasswordChange($account);
        }
        if ($login['step'] === 'otp') {
            return $this->sendLoginOtp($account, ['username' => $account['username']]);
        }

        session()->remove(self::OTP_SESSION_KEY);
        AccountSession::start($account);

        return redirect()->to(site_url('dashboard'), 303)->noCache();
    }

    private function pendingOtp(): ?array
    {
        $pending = session()->get(self::OTP_SESSION_KEY);
        return is_array($pending) ? $pending : null;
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
        $pending = session()->get(self::OTP_SESSION_KEY);
        $pending = is_array($pending) ? $pending : [];

        return $this->page('auth/otp', [
            'title' => 'Verify your sign-in',
            'errors' => $errors,
            'expiresAt' => (int) ($pending['expires'] ?? 0),
            'resendAt' => (int) ($pending['resend_at'] ?? 0),
            'attempts' => (int) ($pending['attempts'] ?? 0),
        ], $status);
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
