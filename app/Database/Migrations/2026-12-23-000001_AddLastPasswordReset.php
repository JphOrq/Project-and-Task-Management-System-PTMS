<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AddLastPasswordReset extends Migration
{
    public function up(): void
    {
        $users = $this->db->protectIdentifiers('ptms_users', true);
        $activity = $this->db->protectIdentifiers('ptms_activity', true);

        // Add the column without a default first so existing users keep their original password age.
        if (
            !$this->db->fieldExists('last_password_reset', 'ptms_users')
            && !$this->db->query("ALTER TABLE {$users} ADD COLUMN last_password_reset DATETIME NULL AFTER updated_at")
        ) {
            throw new RuntimeException('Unable to add the last password reset date.');
        }

        $backfill = "UPDATE {$users} AS u
            LEFT JOIN (
                SELECT actor_id, MAX(created_at) AS changed_at
                FROM {$activity}
                WHERE subject_type = 'account' AND subject_id = actor_id
                  AND action IN ('password_changed', 'password_reset')
                GROUP BY actor_id
            ) AS history ON history.actor_id = u.id
            SET u.last_password_reset = COALESCE(history.changed_at, u.created_at)
            WHERE u.last_password_reset IS NULL";
        if (
            !$this->db->query($backfill)
            || !$this->db->query("ALTER TABLE {$users} MODIFY COLUMN last_password_reset DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER updated_at")
        ) {
            throw new RuntimeException('Unable to initialize the last password reset dates.');
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('ptms_users', 'last_password_reset');
    }
}
