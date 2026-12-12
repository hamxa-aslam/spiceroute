<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('device_id')->unique();
            $table->string('platform')->nullable();
            $table->string('app_version')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_pull_cursor')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'last_seen_at']);
        });

        Schema::create('sync_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('sync_devices')->cascadeOnDelete();
            $table->uuid('batch_uuid')->unique();
            $table->timestamp('pushed_at')->nullable();
            $table->string('status')->default('received'); // received/processed/failed/partial
            $table->json('summary')->nullable();
            $table->timestamps();
        });

        Schema::create('sync_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('sync_devices')->cascadeOnDelete();
            $table->string('entity_type');
            $table->uuid('client_uuid')->nullable();
            $table->json('payload')->nullable();
            $table->json('server_state')->nullable();
            $table->string('status')->default('unresolved'); // unresolved/resolved/discarded
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'entity_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_conflicts');
        Schema::dropIfExists('sync_batches');
        Schema::dropIfExists('sync_devices');
    }
};
