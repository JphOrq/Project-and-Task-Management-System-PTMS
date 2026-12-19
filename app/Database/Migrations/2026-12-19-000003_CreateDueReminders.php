<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateDueReminders extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'delivery_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'user_id' => ['type' => 'INT', 'unsigned' => true],
            'sent_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('delivery_key', true);
        $this->forge->addForeignKey('user_id', 'ptms_users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('ptms_due_reminders', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('ptms_due_reminders', true);
    }
}
