<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['registration_no', 'name', 'type', 'capacity', 'notes', 'is_active'])]
class Vehicle extends Model
{
    protected function casts(): array
    {
        return ['capacity' => 'decimal:3', 'is_active' => 'boolean'];
    }
}
