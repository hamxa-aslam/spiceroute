<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['variant_id', 'cost_price', 'minimum_selling_price', 'standard_selling_price', 'effective_from', 'created_by'])]
class ProductPrice extends Model
{
    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'minimum_selling_price' => 'decimal:2',
            'standard_selling_price' => 'decimal:2',
            'effective_from' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
