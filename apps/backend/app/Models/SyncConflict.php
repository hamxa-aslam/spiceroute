<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['device_id', 'entity_type', 'client_uuid', 'payload', 'server_state', 'status', 'resolution_note', 'resolved_by'])]
class SyncConflict extends Model
{
    protected function casts(): array
    {
        return ['payload' => 'array', 'server_state' => 'array'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(SyncDevice::class, 'device_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
