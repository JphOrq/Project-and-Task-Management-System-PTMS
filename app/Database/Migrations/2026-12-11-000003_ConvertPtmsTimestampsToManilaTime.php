<?php

namespace App\Database\Migrations;

use App\Libraries\Transaction;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;

class ConvertPtmsTimestampsToManilaTime extends Migration
{
    private const PREVIOUSLY_UTC = [
        'ptms_users' => ['created_at', 'updated_at', 'reset_expires_at', 'otp_expires'],
        'ptms_projects' => ['created_at', 'updated_at'],
        'ptms_tasks' => ['created_at', 'updated_at'],
        'ptms_activity' => ['created_at'],
    ];

    public function up(): void
    {
        $this->shiftHours(8);
    }

    public function down(): void
    {
        $this->shiftHours(-8);
    }

    private function shiftHours(int $hours): void
    {
        Transaction::run(static function (BaseConnection $database) use ($hours): bool {
            foreach (self::PREVIOUSLY_UTC as $table => $columns) {
                $builder = $database->table($table);
                foreach ($columns as $column) {
                    $field = $database->escapeIdentifiers($column);
                    $builder->set($column, "TIMESTAMPADD(HOUR, {$hours}, {$field})", false);
                }
                if (!$builder->update()) {
                    return false;
                }
            }

            return true;
        }, $this->db);
    }
}
