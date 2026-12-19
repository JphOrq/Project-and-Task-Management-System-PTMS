<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class CreateTaskUpdates extends Migration
{
    public function up(): void
    {
        $reference = ['type' => 'INT', 'unsigned' => true];
        $this->forge->addField([
            'id' => $reference + ['auto_increment' => true],
            'project_id' => $reference,
            'task_id' => $reference,
            'author_id' => $reference + ['null' => true],
            'message' => ['type' => 'TEXT'],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['task_id', 'id']);
        $this->forge->addForeignKey('project_id', 'ptms_projects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('task_id', 'ptms_tasks', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('author_id', 'ptms_users', 'id', 'RESTRICT', 'SET NULL');
        $this->forge->createTable('ptms_task_updates', true, ['ENGINE' => 'InnoDB']);

        if (!$this->db->fieldExists('task_update_id', 'ptms_documents')) {
            $this->forge->addColumn('ptms_documents', ['task_update_id' => $reference + ['null' => true]]);
        }
        $this->forge->addForeignKey('task_update_id', 'ptms_task_updates', 'id', 'RESTRICT', 'SET NULL', 'ptms_document_update_fk');
        if (!$this->forge->processIndexes('ptms_documents')) {
            throw new RuntimeException('Unable to link documents to task updates.');
        }
    }

    public function down(): void
    {
        $this->forge->dropForeignKey('ptms_documents', 'ptms_document_update_fk');
        $this->forge->dropColumn('ptms_documents', 'task_update_id');
        $this->forge->dropTable('ptms_task_updates', true);
    }
}
