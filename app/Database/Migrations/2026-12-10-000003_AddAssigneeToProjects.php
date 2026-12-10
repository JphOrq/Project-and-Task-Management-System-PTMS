<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AddAssigneeToProjects extends Migration
{
    private const FOREIGN_KEY = 'ptms_projects_assignee_fk';

    public function up(): void
    {
        $table = 'ptms_projects';
        if (!$this->db->fieldExists('assignee_id', $table) && !$this->forge->addColumn($table, [
            'assignee_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'owner_id'],
        ])) {
            throw new RuntimeException('Unable to add the project assignee column.');
        }
        if (!isset($this->db->getForeignKeyData($table)[self::FOREIGN_KEY])) {
            $this->forge->addForeignKey('assignee_id', 'ptms_users', 'id', 'RESTRICT', 'SET NULL', self::FOREIGN_KEY);
            if (!$this->forge->processIndexes($table)) {
                throw new RuntimeException('Unable to add the project assignee foreign key.');
            }
        }
    }

    public function down(): void
    {
        $this->forge->dropForeignKey('ptms_projects', self::FOREIGN_KEY);
        $this->forge->dropColumn('ptms_projects', 'assignee_id');
    }
}
