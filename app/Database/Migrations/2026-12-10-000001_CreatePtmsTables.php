<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePtmsTables extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true];
        $reference = ['type' => 'INT', 'unsigned' => true];
        $optionalReference = $reference + ['null' => true];
        $string = static fn(int $length): array => ['type' => 'VARCHAR', 'constraint' => $length];
        $date = ['type' => 'DATE', 'null' => true];
        $dateTime = ['type' => 'DATETIME'];
        $timestamps = ['created_at' => $dateTime, 'updated_at' => $dateTime];
        $options = ['ENGINE' => 'InnoDB'];

        $this->forge->addField([
            'id' => $id,
            'name' => $string(100),
            'email' => $string(254),
            'password_hash' => $string(255),
            'role' => $string(16) + ['default' => 'member'],
            'session_version' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
            'reset_hash' => $string(64) + ['null' => true],
            'reset_expires_at' => $dateTime + ['null' => true],
        ] + $timestamps);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('email');
        $this->forge->addUniqueKey('reset_hash');
        $this->forge->createTable('ptms_users', true, $options);

        $this->forge->addField([
            'id' => $id,
            'owner_id' => $reference,
            'title' => $string(150),
            'description' => ['type' => 'TEXT'],
            'status' => $string(20),
            'due_date' => $date,
        ] + $timestamps);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['owner_id', 'status']);
        $this->forge->addForeignKey('owner_id', 'ptms_users', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('ptms_projects', true, $options);

        $this->forge->addField([
            'id' => $id,
            'project_id' => $reference,
            'assignee_id' => $optionalReference,
            'title' => $string(150),
            'description' => ['type' => 'TEXT'],
            'status' => $string(20),
            'priority' => $string(16),
            'due_date' => $date,
        ] + $timestamps);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['project_id', 'status']);
        $this->forge->addKey(['assignee_id', 'status']);
        $this->forge->addForeignKey('project_id', 'ptms_projects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('assignee_id', 'ptms_users', 'id', 'RESTRICT', 'SET NULL');
        $this->forge->createTable('ptms_tasks', true, $options);

        $this->forge->addField([
            'id' => $id,
            'actor_id' => $optionalReference,
            'action' => $string(48),
            'subject_type' => $string(24),
            'subject_id' => $optionalReference,
            'description' => $string(255),
            'created_at' => $dateTime,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['actor_id', 'id']);
        $this->forge->addForeignKey('actor_id', 'ptms_users', 'id', 'RESTRICT', 'SET NULL');
        $this->forge->createTable('ptms_activity', true, $options);

        $this->forge->addField([
            'bucket' => $string(64),
            'hits' => ['type' => 'INT', 'unsigned' => true],
            'expires_at' => ['type' => 'INT', 'unsigned' => true],
        ]);
        $this->forge->addKey('bucket', true);
        $this->forge->addKey('expires_at');
        $this->forge->createTable('ptms_rate_limits', true, $options);
    }

    public function down(): void
    {
        foreach (['ptms_rate_limits', 'ptms_activity', 'ptms_tasks', 'ptms_projects', 'ptms_users'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
