<?php

namespace App\Models;

use App\Libraries\Username;
use CodeIgniter\Model;

class UserModel extends Model
{
    public const ROLES = ['member' => 'Member', 'admin' => 'Administrator'];

    protected $table = 'ptms_users';
    protected $allowedFields = ['name', 'username', 'email', 'password_hash', 'role', 'session_version', 'reset_hash', 'reset_expires_at'];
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
