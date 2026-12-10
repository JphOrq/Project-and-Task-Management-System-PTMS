<?php

namespace App\Models;

use App\Libraries\Username;
use CodeIgniter\Model;
use DateTimeImmutable;
use DateTimeZone;

class UserModel extends Model
{
    public const ROLES = ['member' => 'Member', 'admin' => 'Administrator'];

    protected $table = 'ptms_users';
    protected $allowedFields = [
        'name', 'username', 'email', 'password_hash', 'role', 'session_version', 'reset_hash', 'reset_expires_at',
        'ip_address', 'ip_created', 'generated_otp', 'otp_expires',
    ];
    protected $useTimestamps = true;

    public function byEmail(string $email): ?array
    {
        return $this->where('email', $email)->first();
    }

    public function availableUsername(string $base): string
    {
        $users = $this->builder()->select('username')->like('username', $base, 'after')->get()->getResultArray();

        return Username::available($base, array_fill_keys(array_column($users, 'username'), true));
    }

    public function forLoginUpdate(int $id): ?array
    {
        $table = $this->db->protectIdentifiers($this->table, true);

        return $this->db->query("SELECT * FROM {$table} WHERE id = ? FOR UPDATE", [$id])->getRowArray();
    }

    public static function requiresOtp(array $account): bool
    {
        return (string) ($account['2FA'] ?? '') !== '0';
    }

    public function issueLoginOtp(int $id, int $version, string $digest, int $expires): bool
    {
        return $this->where('session_version', $version)->where('2FA !=', 0)->update($id, [
            'generated_otp' => $digest,
            'otp_expires' => gmdate('Y-m-d H:i:s', $expires),
        ]) && $this->db->affectedRows() === 1;
    }

    public function discardLoginOtp(int $id, string $digest): void
    {
        $this->where('generated_otp', $digest)->update($id, [
            'generated_otp' => null,
            'otp_expires' => null,
        ]);
    }

    public function recordLogin(array $account, string $ipAddress, bool $verifiedOtp): bool
    {
        $changes = $verifiedOtp ? ['generated_otp' => null, 'otp_expires' => null] : [];
        if (filter_var($ipAddress, FILTER_VALIDATE_IP) !== false) {
            $ip = inet_ntop(inet_pton($ipAddress));
            $stored = (string) $account['ip_address'];
            $addresses = $stored === '' ? [] : explode(',', $stored);
            $recent = array_filter($addresses, static fn (string $address): bool => $address !== $ip);
            $recent[] = $ip;
            $history = implode(',', array_slice($recent, -5));
            if ($stored !== $history) {
                $changes['ip_address'] = $history;
            }
            if (!in_array($ip, $addresses, true)) {
                $changes['ip_created'] = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d H:i:s');
            }
        }

        return $changes === [] || $this->update((int) $account['id'], $changes);
    }

    public function resetAccount(string $hash): ?array
    {
        return $this->where('reset_hash', $hash)->where('reset_expires_at >', date('Y-m-d H:i:s'))->first();
    }

    public function consumeReset(int $id, string $hash, string $passwordHash): bool
    {
        $now = date('Y-m-d H:i:s');
        $this->builder()->where('id', $id)->where('reset_hash', $hash)->where('reset_expires_at >', $now)
            ->set('session_version', 'session_version + 1', false)
            ->update([
                'password_hash' => $passwordHash,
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
