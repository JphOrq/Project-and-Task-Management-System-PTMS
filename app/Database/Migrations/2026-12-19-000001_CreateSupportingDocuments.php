<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSupportingDocuments extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'project_id' => ['type' => 'INT', 'unsigned' => true],
            'task_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'original_name' => ['type' => 'VARCHAR', 'constraint' => 255],
            'stored_name' => ['type' => 'CHAR', 'constraint' => 32],
            'size_bytes' => ['type' => 'INT', 'unsigned' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('stored_name');
        $this->forge->addKey(['project_id', 'task_id']);
        $this->forge->addKey('task_id');
        $this->forge->addForeignKey('project_id', 'ptms_projects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('task_id', 'ptms_tasks', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('ptms_documents', false, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('ptms_documents', true);
    }
}
