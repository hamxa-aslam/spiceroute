<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            // Configurable low-stock threshold in the variant's stock unit.
            // NULL means the variant has no reorder level configured and will
            // not raise low-stock alerts (PRD §17 low inventory).
            $table->decimal('reorder_level', 14, 3)->nullable()->after('pack_size');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('reorder_level');
        });
    }
};
