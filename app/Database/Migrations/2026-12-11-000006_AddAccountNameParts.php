<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAccountNameParts extends Migration
{
    public function up(): void
    {
        // Name fields are no longer used by PTMS.
    }

    public function down(): void
    {
        // Removed by migration 2026-12-11-000008.
    }
}
