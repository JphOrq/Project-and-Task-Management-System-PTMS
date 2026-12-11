<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class RenameProfilePhotoMime extends Migration
{
    public function up(): void
    {
        $this->rename('profile_photo_mime', 'photo_format');
    }

    public function down(): void
    {
        $this->rename('photo_format', 'profile_photo_mime');
    }

    private function rename(string $from, string $to): void
    {
        $table = 'ptms_users';
        $columns = $this->db->getFieldNames($table);
        if (!in_array($from, $columns, true) && in_array($to, $columns, true)) {
            return;
        }
        if (!$this->forge->modifyColumn($table, [
            $from => ['name' => $to, 'type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
        ])) {
            throw new RuntimeException("Unable to rename {$from} to {$to}.");
        }
    }
}
