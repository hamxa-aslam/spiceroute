<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create("employee_salary_payments", function (Blueprint $table) {
            $table->id();
            $table->foreignId("employee_id")->constrained("employees")->cascadeOnDelete();
            $table->string("type", 20); // monthly|daily
            $table->date("period_month")->nullable(); // first day of month for monthly
            $table->date("work_date")->nullable(); // for daily wage
            $table->decimal("days_worked", 8, 2)->nullable();
            $table->decimal("rate", 14, 2)->default(0);
            $table->decimal("gross_amount", 14, 2)->default(0);
            $table->decimal("advance_deduction", 14, 2)->default(0);
            $table->decimal("net_amount", 14, 2)->default(0);
            $table->string("payment_method", 50)->nullable();
            $table->string("reference")->nullable();
            $table->text("notes")->nullable();
            $table->date("paid_at")->nullable();
            $table->foreignId("created_by")->nullable()->constrained("users")->nullOnDelete();
            $table->timestamps();

            $table->index(["employee_id", "type"]);
            $table->index(["period_month"]);
            $table->index(["work_date"]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists("employee_salary_payments");
    }
};
