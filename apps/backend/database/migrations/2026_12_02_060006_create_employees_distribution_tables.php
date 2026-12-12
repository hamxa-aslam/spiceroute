<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('employee_no')->unique();
            $table->string('name');
            $table->string('role')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->date('joined_at')->nullable();
            $table->string('salary_type')->default('monthly');
            $table->decimal('base_salary', 14, 2)->default(0);
            $table->decimal('daily_rate', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('registration_no')->unique();
            $table->string('name');
            $table->decimal('capacity', 14, 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->string('trip_no')->unique();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->date('trip_date');
            $table->text('destinations')->nullable();
            $table->string('status')->default('planned'); // planned/loading/active/returned/settled/cancelled
            $table->timestamp('started_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('trip_salesmen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('role')->nullable();
            $table->timestamps();
            $table->unique(['trip_id', 'employee_id']);
        });

        Schema::create('loading_sheets', function (Blueprint $table) {
            $table->id();
            $table->string('loading_no')->unique();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('status')->default('draft'); // draft/approved
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loading_sheet_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loading_sheet_id')->constrained('loading_sheets')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants');
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->decimal('expected_selling_price', 14, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('trip_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->string('category');
            $table->decimal('amount', 14, 2);
            $table->text('description')->nullable();
            $table->string('status')->default('recorded');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('trip_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->unique()->constrained('trips')->cascadeOnDelete();
            $table->string('status')->default('draft'); // draft/approved
            $table->decimal('cash_collected', 14, 2)->default(0);
            $table->decimal('credit_sales', 14, 2)->default(0);
            $table->decimal('sellable_returned', 14, 2)->default(0);
            $table->decimal('damaged_returned', 14, 2)->default(0);
            $table->decimal('expired_returned', 14, 2)->default(0);
            $table->decimal('expenses_total', 14, 2)->default(0);
            $table->decimal('variance', 14, 2)->default(0);
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->string('scope'); // product/variant/category/global
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('rate_type'); // percent/fixed
            $table->decimal('rate', 14, 4);
            $table->timestamp('effective_from');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('sales_invoice_id')->constrained('sales_invoices');
            $table->foreignId('commission_rule_id')->constrained('commission_rules');
            $table->decimal('base_amount', 14, 2);
            $table->decimal('commission_amount', 14, 2);
            $table->string('status')->default('pending');
            $table->timestamp('earned_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'sales_invoice_id', 'commission_rule_id'], 'commissions_unique_earning');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('commission_rules');
        Schema::dropIfExists('trip_settlements');
        Schema::dropIfExists('trip_expenses');
        Schema::dropIfExists('loading_sheet_items');
        Schema::dropIfExists('loading_sheets');
        Schema::dropIfExists('trip_salesmen');
        Schema::dropIfExists('trips');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('employees');
    }
};
