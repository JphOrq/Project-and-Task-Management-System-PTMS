<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class ConvertIpCreatedToManilaTime extends Migration
{
    public function up(): void
    {
        $this->shiftHours(8);
    }

    public function down(): void
    {
        $this->shiftHours(-8);
    }

    private function shiftHours(int $hours): void
    {
        $table = $this->db->protectIdentifiers('ptms_users', true);
        if (!$this->db->query("UPDATE {$table} SET ip_created = TIMESTAMPADD(HOUR, ?, ip_created) WHERE ip_created IS NOT NULL", [$hours])) {
            throw new RuntimeException('Unable to convert the saved IP timestamps.');
        }
    }
}
