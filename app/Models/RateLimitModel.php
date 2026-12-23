<?php

namespace App\Models;

use CodeIgniter\Model;

class RateLimitModel extends Model
{
    protected $table = 'ptms_rate_limits';
    protected $primaryKey = 'bucket';
    protected $useAutoIncrement = false;
    protected $allowedFields = ['hits', 'expires_at'];

    public function take(string $bucket, int $maximum, int $window): bool
    {
        $now = time();
        $key = hash('sha256', $bucket);
        $table = $this->db->protectIdentifiers($this->table, true);
        $onConflict = $this->db->DBDriver === 'SQLite3'
            ? 'ON CONFLICT(bucket) DO UPDATE SET hits = CASE WHEN expires_at > ? THEN MIN(hits + 1, ?) ELSE 1 END,
               expires_at = CASE WHEN expires_at > ? THEN expires_at ELSE excluded.expires_at END'
            : 'ON DUPLICATE KEY UPDATE hits = IF(expires_at > ?, LEAST(hits + 1, ?), 1),
               expires_at = IF(expires_at > ?, expires_at, VALUES(expires_at))';
        $result = $this->db->query(
            "INSERT INTO {$table} (bucket, hits, expires_at) VALUES (?, 1, ?) {$onConflict}",
            [$key, $now + $window, $now, $maximum + 1, $now],
        );
        if ($result === false) {
            return false;
        }

        $row = $this->find($key);
        if (random_int(1, 100) === 1) {
            $this->builder()->where('expires_at <=', $now)->delete();
        }

        return $row !== null && (int) $row['hits'] <= $maximum;
    }
}
