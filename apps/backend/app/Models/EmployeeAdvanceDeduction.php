<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_advance_id', 'deduction_date', 'amount', 'type', 'reference', 'notes', 'created_by'])]
class EmployeeAdvanceDeduction extends Model
{
    protected function casts(): array
    {
        return [
            'deduction_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function advance(): BelongsTo { return $this->belongsTo(EmployeeAdvance::class, 'employee_advance_id'); }
    public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
