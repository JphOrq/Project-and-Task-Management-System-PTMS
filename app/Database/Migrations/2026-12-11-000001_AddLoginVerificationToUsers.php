<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AddLoginVerificationToUsers extends Migration
{
    private const COLUMNS = [
        '2FA' => ['type' => 'TINYINT', 'unsigned' => true, 'null' => false, 'default' => 1],
        'ip_address' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        'ip_created' => ['type' => 'DATETIME', 'null' => true],
        'generated_otp' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
        'otp_expires' => ['type' => 'DATETIME', 'null' => true],
    ];

    public function up(): void
    {
        $existing = $this->db->getFieldNames('ptms_users');
        $columns = array_diff_key(self::COLUMNS, array_flip($existing));
        if ($columns !== [] && !$this->forge->addColumn('ptms_users', $columns)) {
            throw new RuntimeException('Unable to add the sign-in verification columns.');
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('ptms_users', array_keys(self::COLUMNS));
    }
}
