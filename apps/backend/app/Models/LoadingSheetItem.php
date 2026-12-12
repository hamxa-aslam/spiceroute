<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['loading_sheet_id', 'variant_id', 'batch_no', 'expiry_date', 'quantity', 'unit_cost', 'expected_selling_price'])]
class LoadingSheetItem extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'expected_selling_price' => 'decimal:2', 'expiry_date' => 'date'];
    }

    public function loadingSheet(): BelongsTo
    {
        return $this->belongsTo(LoadingSheet::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
