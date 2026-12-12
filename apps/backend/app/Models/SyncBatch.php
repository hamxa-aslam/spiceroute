<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['device_id', 'batch_uuid', 'pushed_at', 'status', 'summary'])]
class SyncBatch extends Model
{
    protected function casts(): array
    {
        return ['pushed_at' => 'datetime', 'summary' => 'array'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(SyncDevice::class, 'device_id');
    }
}
