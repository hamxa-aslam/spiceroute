<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'device_id', 'platform', 'app_version', 'last_seen_at', 'last_pull_cursor'])]
class SyncDevice extends Model
{
    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(SyncBatch::class, 'device_id');
    }

    public function conflicts(): HasMany
    {
        return $this->hasMany(SyncConflict::class, 'device_id');
    }
}
