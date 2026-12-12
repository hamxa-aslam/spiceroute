<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->string('advance_no')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('advance_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('recovered_amount', 14, 2)->default(0);
            $table->decimal('balance', 14, 2);
            $table->string('status')->default('open'); // open, partially_settled, settled, cancelled
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->nullOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
            $table->index('advance_date');
        });

        Schema::create('employee_advance_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_advance_id')->constrained('employee_advances')->cascadeOnDelete();
            $table->date('deduction_date');
            $table->decimal('amount', 14, 2);
            $table->string('type')->default('deduction'); // deduction, repayment, adjustment
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_advance_id', 'deduction_date'], 'ead_advance_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_advance_deductions');
        Schema::dropIfExists('employee_advances');
    }
};
