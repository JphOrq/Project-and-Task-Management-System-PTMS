<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AllowDuplicateUserEmails extends Migration
{
    public function up(): void
    {
        $table = 'ptms_users';
        if (isset($this->db->getIndexData($table)['email'])) {
            if (!$this->forge->dropKey($table, 'email', false)) {
                throw new RuntimeException('Unable to remove the email uniqueness constraint.');
            }
        }

        $this->forge->addKey('email', false, false, 'email');
        if (!$this->forge->processIndexes($table)) {
            throw new RuntimeException('Unable to add the email lookup index.');
        }
    }

    public function down(): void
    {
        $table = 'ptms_users';
        if (isset($this->db->getIndexData($table)['email'])) {
            if (!$this->forge->dropKey($table, 'email', false)) {
                throw new RuntimeException('Unable to remove the email lookup index.');
            }
        }

        $this->forge->addUniqueKey('email', 'email');
        if (!$this->forge->processIndexes($table)) {
            throw new RuntimeException('Unable to restore the unique email constraint.');
        }
    }
}
