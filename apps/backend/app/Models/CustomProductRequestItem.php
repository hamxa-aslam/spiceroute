<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'custom_product_request_id', 'product_id', 'variant_id', 'product_name',
    'variant_name', 'requested_unit', 'quantity', 'requested_price', 'notes',
])]
class CustomProductRequestItem extends Model
{
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'requested_price' => 'decimal:2',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(CustomProductRequest::class, 'custom_product_request_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
