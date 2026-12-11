<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class RemoveAccountNameParts extends Migration
{
    public function up(): void
    {
        $table = 'ptms_users';
        foreach (['first_name', 'last_name'] as $column) {
            if (in_array($column, $this->db->getFieldNames($table), true)
                && !$this->forge->dropColumn($table, $column)) {
                throw new RuntimeException("Unable to remove the {$column} column.");
            }
        }
    }

    public function down(): void
    {
        $columns = [
            'first_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'last_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
        ];
        if (!$this->forge->addColumn('ptms_users', $columns)) {
            throw new RuntimeException('Unable to restore the account name fields.');
        }
    }
}
