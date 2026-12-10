<?php

namespace App\Database\Migrations;

use App\Libraries\Username;
use CodeIgniter\Database\Migration;
use RuntimeException;

class AddUsernameToUsers extends Migration
{
    public function up(): void
    {
        $table = 'ptms_users';
        $column = ['type' => 'VARCHAR', 'constraint' => Username::MAX_LENGTH];
        if (!$this->db->fieldExists('username', $table)
            && !$this->forge->addColumn($table, ['username' => $column + ['null' => true, 'after' => 'name']])) {
            throw new RuntimeException('Unable to add the username column.');
        }
        if (!isset($this->db->getIndexData($table)['username'])) {
            $this->forge->addUniqueKey('username', 'username');
            if (!$this->forge->processIndexes($table)) {
                throw new RuntimeException('Unable to add the unique username index.');
            }
        }

        $takenRows = $this->db->table($table)->select('username')->where('username IS NOT NULL')->get()->getResultArray();
        $taken = array_fill_keys(array_column($takenRows, 'username'), true);
        $existingUsers = $this->db->table($table)->select('id, name')->where('username', null)->orderBy('id')->get()->getResultArray();
        foreach ($existingUsers as $user) {
            $username = Username::available(Username::fromFullName($user['name']), $taken);
            if (!$this->db->table($table)->where('id', $user['id'])->update(['username' => $username])) {
                throw new RuntimeException('Unable to fill an existing account username.');
            }
            $taken[$username] = true;
        }

        if (!$this->forge->modifyColumn($table, ['username' => $column + ['null' => false]])) {
            throw new RuntimeException('Unable to make usernames required.');
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('ptms_users', 'username');
    }
}
