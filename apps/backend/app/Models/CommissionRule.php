<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['scope', 'reference_id', 'rate_type', 'rate', 'effective_from', 'is_active'])]
class CommissionRule extends Model
{
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'is_active' => 'boolean',
            'effective_from' => 'datetime',
        ];
    }
}
