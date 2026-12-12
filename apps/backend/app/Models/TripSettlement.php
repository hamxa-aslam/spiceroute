<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['trip_id', 'status', 'cash_collected', 'credit_sales', 'sellable_returned', 'damaged_returned', 'expired_returned', 'expenses_total', 'variance', 'settled_by', 'approved_by', 'settled_at'])]
class TripSettlement extends Model
{
    protected function casts(): array
    {
        return [
            'cash_collected' => 'decimal:2',
            'credit_sales' => 'decimal:2',
            'sellable_returned' => 'decimal:2',
            'damaged_returned' => 'decimal:2',
            'expired_returned' => 'decimal:2',
            'expenses_total' => 'decimal:2',
            'variance' => 'decimal:2',
            'settled_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
