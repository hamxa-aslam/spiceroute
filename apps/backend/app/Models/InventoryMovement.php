<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'stock_location_id', 'variant_id', 'quantity', 'unit_cost', 'movement_type',
    'reference_type', 'reference_id', 'batch_no', 'expiry_date', 'occurred_at',
    'created_by', 'reason', 'client_uuid', 'created_at',
])]
class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'expiry_date' => 'date',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Inventory movements are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Inventory movements are append-only and cannot be deleted.');
        });
    }

    public function stockLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
