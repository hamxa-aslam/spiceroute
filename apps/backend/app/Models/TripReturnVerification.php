<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'trip_id', 'variant_id', 'batch_no', 'expiry_date', 'loaded_qty', 'sold_qty',
    'sellable_returned_qty', 'damaged_returned_qty', 'expired_returned_qty', 'missing_qty',
    'status', 'sellable_location_id', 'non_sellable_location_id', 'notes', 'verified_by', 'verified_at', 'created_by',
])]
class TripReturnVerification extends Model
{
    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'loaded_qty' => 'decimal:3',
            'sold_qty' => 'decimal:3',
            'sellable_returned_qty' => 'decimal:3',
            'damaged_returned_qty' => 'decimal:3',
            'expired_returned_qty' => 'decimal:3',
            'missing_qty' => 'decimal:3',
            'verified_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo { return $this->belongsTo(Trip::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function sellableLocation(): BelongsTo { return $this->belongsTo(StockLocation::class, 'sellable_location_id'); }
    public function nonSellableLocation(): BelongsTo { return $this->belongsTo(StockLocation::class, 'non_sellable_location_id'); }
}
