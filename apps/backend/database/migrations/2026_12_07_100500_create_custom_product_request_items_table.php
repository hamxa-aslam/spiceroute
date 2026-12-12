<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * No-op: items table is created in 2026_12_07_100500_create_custom_product_requests_table.php
     * to avoid same-timestamp ordering issues. Kept as harmless placeholder.
     */
    public function up(): void
    {
        // No-op: combined into 2026_12_07_100500_create_custom_product_requests_table.php
    }

    public function down(): void
    {
        // handled by the primary migration
    }
};
