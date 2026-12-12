<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'pricing_rule'])]
class CustomerType extends Model
{
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}