<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['trip_id', 'category', 'amount', 'description', 'status', 'recorded_by', 'verified_by'])]
class TripExpense extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
