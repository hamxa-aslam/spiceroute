<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_return_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants');
            $table->string('batch_no', 64)->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('loaded_qty', 14, 3)->default(0);
            $table->decimal('sold_qty', 14, 3)->default(0);
            $table->decimal('sellable_returned_qty', 14, 3)->default(0);
            $table->decimal('damaged_returned_qty', 14, 3)->default(0);
            $table->decimal('expired_returned_qty', 14, 3)->default(0);
            $table->decimal('missing_qty', 14, 3)->default(0);
            $table->string('status')->default('draft'); // draft, verified
            $table->foreignId('sellable_location_id')->nullable()->constrained('stock_locations')->nullOnDelete();
            $table->foreignId('non_sellable_location_id')->nullable()->constrained('stock_locations')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['trip_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_return_verifications');
    }
};
