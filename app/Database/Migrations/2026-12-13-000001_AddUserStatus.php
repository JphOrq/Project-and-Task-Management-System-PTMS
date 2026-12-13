<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AddUserStatus extends Migration
{
    public function up(): void
    {
        if (!$this->forge->addColumn('ptms_users', [
            'status' => ['type' => 'TINYINT', 'unsigned' => true, 'null' => false, 'default' => 1],
        ])) {
            throw new RuntimeException('Unable to add the user status column.');
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('ptms_users', 'status');
    }
}
