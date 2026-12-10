<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class RecordVerifiedLoginIp extends Migration
{
    private const COLUMNS = [
        'otp_verified_ip' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
        'otp_verified_on' => ['type' => 'DATE', 'null' => true],
    ];

    public function up(): void
    {
        $columns = array_diff_key(self::COLUMNS, array_flip($this->db->getFieldNames('ptms_users')));
        if ($columns !== [] && !$this->forge->addColumn('ptms_users', $columns)) {
            throw new RuntimeException('Unable to add the verified sign-in IP columns.');
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('ptms_users', array_keys(self::COLUMNS));
    }
}
