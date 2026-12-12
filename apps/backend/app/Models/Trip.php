<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['trip_no', 'warehouse_id', 'vehicle_id', 'trip_date', 'destinations', 'distance_km', 'fuel_liters', 'notes', 'status', 'started_at', 'returned_at', 'settled_at', 'created_by'])]
class Trip extends Model
{
    protected function casts(): array
    {
        return [
            'trip_date' => 'date',
            'distance_km' => 'decimal:2',
            'fuel_liters' => 'decimal:2',
            'started_at' => 'datetime',
            'returned_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function salesmen(): HasMany
    {
        return $this->hasMany(TripSalesman::class);
    }

    public function loadingSheets(): HasMany
    {
        return $this->hasMany(LoadingSheet::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(TripExpense::class);
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(TripSettlement::class);
    }

    public function returnVerifications(): HasMany
    {
        return $this->hasMany(TripReturnVerification::class);
    }
}
