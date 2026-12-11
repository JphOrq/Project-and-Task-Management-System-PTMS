<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AddAccountNameParts extends Migration
{
    private const COLUMNS = [
        'first_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
        'last_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
    ];

    public function up(): void
    {
        $columns = array_diff_key(self::COLUMNS, array_flip($this->db->getFieldNames('ptms_users')));
        if ($columns !== [] && !$this->forge->addColumn('ptms_users', $columns)) {
            throw new RuntimeException('Unable to add the account name fields.');
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('ptms_users', array_keys(self::COLUMNS));
    }
}
