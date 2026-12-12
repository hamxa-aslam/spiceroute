<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_adjustment_items', function (Blueprint $table) {
            $table->string('batch_no', 64)->nullable()->after('variant_id');
            $table->date('expiry_date')->nullable()->after('batch_no');
        });

        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->string('batch_no', 64)->nullable()->after('variant_id');
            $table->date('expiry_date')->nullable()->after('batch_no');
        });

        Schema::table('loading_sheet_items', function (Blueprint $table) {
            $table->string('batch_no', 64)->nullable()->after('variant_id');
            $table->date('expiry_date')->nullable()->after('batch_no');
        });
    }

    public function down(): void
    {
        Schema::table('loading_sheet_items', function (Blueprint $table) {
            $table->dropColumn(['batch_no', 'expiry_date']);
        });
        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->dropColumn(['batch_no', 'expiry_date']);
        });
        Schema::table('stock_adjustment_items', function (Blueprint $table) {
            $table->dropColumn(['batch_no', 'expiry_date']);
        });
    }
};
