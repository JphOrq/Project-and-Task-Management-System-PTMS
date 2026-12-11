<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AddProfilePhotosToUsers extends Migration
{
    private const COLUMNS = [
        'profile_photo' => ['type' => 'MEDIUMBLOB', 'null' => true],
        'profile_photo_mime' => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
    ];

    public function up(): void
    {
        $table = 'ptms_users';
        $columns = array_diff_key(self::COLUMNS, array_flip($this->db->getFieldNames($table)));
        if ($columns !== [] && !$this->forge->addColumn($table, $columns)) {
            throw new RuntimeException('Unable to add the profile photo columns.');
        }
    }

    public function down(): void
    {
        if (!$this->forge->dropColumn('ptms_users', array_keys(self::COLUMNS))) {
            throw new RuntimeException('Unable to remove the profile photo columns.');
        }
    }
}
