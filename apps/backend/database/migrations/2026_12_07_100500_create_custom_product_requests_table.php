<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_product_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_no')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requester_name')->nullable();
            $table->string('requester_phone')->nullable();
            $table->date('requested_date');
            $table->date('required_by_date')->nullable();
            $table->string('status')->default('pending'); // pending, approved, rejected, converted, cancelled
            $table->text('notes')->nullable();
            $table->text('review_notes')->nullable();
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('converted_sales_order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'requested_date']);
            $table->index('customer_id');
        });

        Schema::create('custom_product_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_product_request_id')->constrained('custom_product_requests')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('product_name');
            $table->string('variant_name')->nullable();
            $table->string('requested_unit')->nullable();
            $table->decimal('quantity', 14, 3);
            $table->decimal('requested_price', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('custom_product_request_id', 'cpri_request_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_product_request_items');
        Schema::dropIfExists('custom_product_requests');
    }
};
