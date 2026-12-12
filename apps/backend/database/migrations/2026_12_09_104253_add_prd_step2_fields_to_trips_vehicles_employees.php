<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            if (!Schema::hasColumn('trips', 'distance_km')) {
                $table->decimal('distance_km', 10, 2)->nullable()->after('destinations');
            }
            if (!Schema::hasColumn('trips', 'fuel_liters')) {
                $table->decimal('fuel_liters', 10, 2)->nullable()->after('distance_km');
            }
            if (!Schema::hasColumn('trips', 'notes')) {
                $table->text('notes')->nullable()->after('fuel_liters');
            }
        });

        Schema::table('vehicles', function (Blueprint $table) {
            if (!Schema::hasColumn('vehicles', 'type')) {
                $table->string('type', 100)->nullable()->after('name');
            }
            if (!Schema::hasColumn('vehicles', 'notes')) {
                $table->text('notes')->nullable()->after('capacity');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            if (Schema::hasColumn('vehicles', 'notes')) $table->dropColumn('notes');
            if (Schema::hasColumn('vehicles', 'type')) $table->dropColumn('type');
        });
        Schema::table('trips', function (Blueprint $table) {
            if (Schema::hasColumn('trips', 'notes')) $table->dropColumn('notes');
            if (Schema::hasColumn('trips', 'fuel_liters')) $table->dropColumn('fuel_liters');
            if (Schema::hasColumn('trips', 'distance_km')) $table->dropColumn('distance_km');
        });
    }
};