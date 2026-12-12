<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['journal_no', 'entry_date', 'reference_type', 'reference_id', 'memo', 'status', 'posted_by', 'posted_at', 'reversal_of_id'])]
class JournalEntry extends Model
{
    protected function casts(): array
    {
        return ['entry_date' => 'date', 'posted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $entry): void {
            if (in_array($entry->getOriginal('status'), ['posted', 'reversed'], true)) {
                throw new \LogicException('Posted journal entries are immutable; create a reversal instead.');
            }
        });

        static::deleting(function (JournalEntry $entry): void {
            if (in_array($entry->status, ['posted', 'reversed'], true)) {
                throw new \LogicException('Posted journal entries cannot be deleted; create a reversal instead.');
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }
}
