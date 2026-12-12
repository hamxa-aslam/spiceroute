<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'symbol', 'allow_decimal', 'is_active'])]
class Unit extends Model
{
    protected function casts(): array
    {
        return ['allow_decimal' => 'boolean', 'is_active' => 'boolean'];
    }
}
