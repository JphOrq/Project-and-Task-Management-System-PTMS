<?php

namespace App\Models;

use App\Libraries\Username;
use CodeIgniter\Model;

class UserModel extends Model
{
    public const ROLES = ['member' => 'Member', 'admin' => 'Administrator'];
    public const ACTIVE = 1;
    public const INACTIVE = 0;
    public const PASSWORD_MIN_LENGTH = 12;
    public const PASSWORD_MAX_LENGTH = 128;
    public const PASSWORD_RULE = 'required|min_length[' . self::PASSWORD_MIN_LENGTH . ']|max_length[' . self::PASSWORD_MAX_LENGTH . ']';
    public const PASSWORD_PATTERNS = [
        'Use no spaces or other whitespace.' => '^(?!.*\p{White_Space})',
        'Include an uppercase letter (A–Z).' => '[A-Z]',
        'Include a lowercase letter (a–z).' => '[a-z]',
        'Include a number (0–9).' => '[0-9]',
        'Include a symbol such as !, @, or #.' => '[\p{P}\p{S}]',
    ];
    public const USERNAME_RULE = 'required|min_length[3]|max_length[64]|regex_match[/\A[a-z0-9]+\z/]';

    private const ACCOUNT_FIELDS = [
        'id', 'name', 'username', 'email', 'password_hash', 'role', 'status', 'session_version', 'reset_hash', 'reset_expires_at',
        'created_at',
        'updated_at',
        'last_password_reset',
        '2FA',
        'ip_address',
        'ip_created',
        'generated_otp',
        'otp_expires',
        'photo_format',
    ];

    protected $table = 'ptms_users';
    protected $allowedFields = [
        'name', 'username', 'email', 'password_hash', 'role', 'status', 'session_version', 'reset_hash', 'reset_expires_at',
        'last_password_reset',
        'ip_address',
        'ip_created',
        'generated_otp',
        'otp_expires',
    ];
    protected $useTimestamps = true;

    public static function passwordRequirementErrors(string $password): array
    {
        $errors = [];
        foreach (self::PASSWORD_PATTERNS as $message => $pattern) {
            if (preg_match('/' . $pattern . '/us', $password) !== 1) {
                $errors[] = $message;
            }
        }

        return $errors;
    }

    public function accountRecord(int $id): ?array
    {
        return $this->select(self::ACCOUNT_FIELDS)->find($id);
    }

    public function managementRecord(int $id): ?array
    {
        return $this->select('id, name, username, email')->find($id);
    }

    public function lockForManagement(int $actorId, int $targetId): array
    {
        $table = $this->db->protectIdentifiers($this->table, true);
        // Lock both accounts in the same order when administrators manage each other.
        $accounts = $this->db->query(
            "SELECT id, name, username, email, role, status, session_version FROM {$table} WHERE id IN (?, ?) ORDER BY id FOR UPDATE",
            [$actorId, $targetId],
        )->getResultArray();

        return array_column($accounts, null, 'id');
    }

    public function ownsProjects(int $id): bool
    {
        return $this->db->table('ptms_projects')->select('id')->where('owner_id', $id)->get(1)->getRowArray() !== null;
    }

    public static function authenticationResetFields(int $version): array
    {
        return [
            'session_version' => $version + 1,
            'reset_hash' => null,
            'reset_expires_at' => null,
            'generated_otp' => null,
            'otp_expires' => null,
        ];
    }

    public function profilePhoto(int $id): ?array
    {
        return $this->builder()->select('profile_photo, photo_format')->where('id', $id)->get()->getRowArray();
    }

    public function saveProfilePhoto(int $id, string $photo, string $mime, ?string $updatedAt = null): bool
    {
        $this->db->initialize();
        $table = $this->db->protectIdentifiers($this->table, true);
        $statement = $this->db->connID->prepare(
            "UPDATE {$table} SET profile_photo = ?, photo_format = ?, updated_at = COALESCE(?, updated_at) WHERE id = ?"
        );
        if ($statement === false) {
            return false;
        }

        // Send the BLOB in binary form to stay within MySQL's packet limit.
        $blob = null;
        try {
            return $statement->bind_param('bssi', $blob, $mime, $updatedAt, $id)
                && $statement->send_long_data(0, $photo) && $statement->execute();
        } finally {
            $statement->close();
        }
    }

    public function byEmail(string $email): ?array
    {
        return $this->where('email', $email)->first();
    }

    public function byEmails(string $email): array
    {
        return $this->where('email', $email)->findAll();
    }

    public function byUsername(string $username): ?array
    {
        return $this->select(self::ACCOUNT_FIELDS)->where('username', $username)->first();
    }

    public function byUsernameAndEmail(string $username, string $email): ?array
    {
        return $this->where('username', $username)->where('email', $email)->first();
    }

    public function availableUsername(string $base): string
    {
        $users = $this->builder()->select('username')->like('username', $base, 'after')->get()->getResultArray();

        return Username::available($base, array_fill_keys(array_column($users, 'username'), true));
    }

    public function forLoginUpdate(int $id): ?array
    {
        $table = $this->db->protectIdentifiers($this->table, true);
        $lock = $this->db->DBDriver === 'SQLite3' ? '' : ' FOR UPDATE';

        return $this->db->query("SELECT * FROM {$table} WHERE id = ?{$lock}", [$id])->getRowArray();
    }

    public static function latestLoginIp(array $account): ?string
    {
        $addresses = self::ipHistory($account);

        return $addresses[array_key_last($addresses)] ?? null;
    }

    public function issueLoginOtp(int $id, int $version, string $digest, int $expires): bool
    {
        $query = $this->builder()->where('id', $id)->where('session_version', $version)
            ->where('status', self::ACTIVE);
        if (!(new ActivityModel($this->db))->renewalOtpRequired($id)) {
            $query->where('2FA !=', 0);
        }

        return $query->update([
            'generated_otp' => $digest,
            'otp_expires' => date('Y-m-d H:i:s', $expires),
            'ip_created' => date('Y-m-d H:i:s'),
        ]) && $this->db->affectedRows() === 1;
    }

    public function discardLoginOtp(int $id, string $digest): void
    {
        $this->builder()->where('id', $id)->where('generated_otp', $digest)->update([
            'generated_otp' => null,
            'otp_expires' => null,
        ]);
    }

    public function recordLogin(array $account, ?string $ip, bool $verifiedOtp, int $signedInAt): bool
    {
        $changes = $verifiedOtp ? ['generated_otp' => null, 'otp_expires' => null] : [];

        if ($ip !== null) {
            $addresses = self::ipHistory($account);
            $recent = array_filter($addresses, static fn (string $address): bool => $address !== $ip);
            $recent[] = $ip;
            $history = implode(',', array_slice($recent, -5));
            if ($account['ip_address'] !== $history) {
                $changes['ip_address'] = $history;
            }
            $recordIpTime = $verifiedOtp
                ? substr((string) ($account['ip_created'] ?? ''), 0, 10) !== date('Y-m-d', $signedInAt)
                : !in_array($ip, $addresses, true);
            if ($recordIpTime) {
                $changes['ip_created'] = date('Y-m-d H:i:s', $signedInAt);
            }
        }

        return $changes === [] || $this->builder()->where('id', (int) $account['id'])->update($changes);
    }

    public static function normalizeIp(string $ipAddress): ?string
    {
        $packed = filter_var($ipAddress, FILTER_VALIDATE_IP) === false ? false : inet_pton($ipAddress);
        if ($packed === false) {
            return null;
        }

        $ip = inet_ntop($packed);

        return $ip === '0.0.0.0' || $ip === '::' || $ip === false ? null : $ip;
    }

    private static function ipHistory(array $account): array
    {
        $history = (string) ($account['ip_address'] ?? '');

        return $history === '' ? [] : explode(',', $history);
    }

    public function issuePasswordReset(int $id, int $version, string $hash, int $expires): bool
    {
        return $this->builder()->where('id', $id)->where('session_version', $version)->where('status', self::ACTIVE)->update([
            'reset_hash' => $hash,
            'reset_expires_at' => date('Y-m-d H:i:s', $expires),
        ]) && $this->db->affectedRows() === 1;
    }

    public function resetAccount(string $hash): ?array
    {
        return $this->where('status', self::ACTIVE)->where('reset_hash', $hash)
            ->where('reset_expires_at >', date('Y-m-d H:i:s'))->first();
    }

    public function consumeReset(int $id, string $hash, string $passwordHash): bool
    {
        $now = date('Y-m-d H:i:s');
        $this->builder()->where('id', $id)->where('status', self::ACTIVE)->where('reset_hash', $hash)->where('reset_expires_at >', $now)
            ->set('session_version', 'session_version + 1', false)
            ->update([
                'password_hash' => $passwordHash,
                'last_password_reset' => $now,
                'reset_hash' => null,
                'reset_expires_at' => null,
                'generated_otp' => null,
                'otp_expires' => null,
                'updated_at' => $now,
            ]);

        return $this->db->affectedRows() === 1;
    }

    public function invalidateReset(int $id, string $hash): void
    {
        $this->where('reset_hash', $hash)->update($id, ['reset_hash' => null, 'reset_expires_at' => null]);
    }

    public function assigneeOptions(): array
    {
        return $this->select('id, name')->orderBy('name')->orderBy('id')->findAll();
    }
}
