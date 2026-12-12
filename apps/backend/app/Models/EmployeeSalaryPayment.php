<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id','type','period_month','work_date','days_worked','rate','gross_amount','advance_deduction','net_amount','payment_method','reference','notes','paid_at','created_by'])]
class EmployeeSalaryPayment extends Model
{
    protected function casts(): array
    {
        return [
            'period_month' => 'date',
            'work_date' => 'date',
            'paid_at' => 'date',
            'days_worked' => 'decimal:2',
            'rate' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'advance_deduction' => 'decimal:2',
            'net_amount' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
