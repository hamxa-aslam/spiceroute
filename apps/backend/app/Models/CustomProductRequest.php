<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'request_no', 'customer_id', 'requested_by', 'requester_name', 'requester_phone',
    'requested_date', 'required_by_date', 'status', 'notes', 'review_notes',
    'gps_lat', 'gps_lng', 'reviewed_by', 'reviewed_at', 'converted_sales_order_id',
    'created_by', 'updated_by',
])]
class CustomProductRequest extends Model
{
    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'required_by_date' => 'date',
            'reviewed_at' => 'datetime',
            'gps_lat' => 'decimal:7',
            'gps_lng' => 'decimal:7',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function convertedSalesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'converted_sales_order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomProductRequestItem::class);
    }
}
