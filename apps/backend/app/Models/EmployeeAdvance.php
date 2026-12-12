<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'advance_no', 'employee_id', 'advance_date', 'amount', 'recovered_amount', 'balance', 'status',
    'payment_method_id', 'cash_account_id', 'bank_account_id', 'reference', 'notes', 'created_by', 'updated_by',
])]
class EmployeeAdvance extends Model
{
    protected function casts(): array
    {
        return [
            'advance_date' => 'date',
            'amount' => 'decimal:2',
            'recovered_amount' => 'decimal:2',
            'balance' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function paymentMethod(): BelongsTo { return $this->belongsTo(PaymentMethod::class); }
    public function cashAccount(): BelongsTo { return $this->belongsTo(CashAccount::class); }
    public function bankAccount(): BelongsTo { return $this->belongsTo(BankAccount::class); }
    public function deductions(): HasMany { return $this->hasMany(EmployeeAdvanceDeduction::class); }
}
