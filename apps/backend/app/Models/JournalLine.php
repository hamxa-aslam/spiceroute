<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['journal_entry_id', 'account_id', 'debit', 'credit', 'description', 'customer_id', 'supplier_id', 'employee_id'])]
class JournalLine extends Model
{
    protected function casts(): array
    {
        return ['debit' => 'decimal:2', 'credit' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(function (JournalLine $line): void {
            $entry = $line->entry ?? JournalEntry::query()->find($line->journal_entry_id);
            if ($entry && in_array($entry->status, ['posted', 'reversed'], true)) {
                throw new \LogicException('Posted journal lines are immutable.');
            }
        });

        static::deleting(function (JournalLine $line): void {
            $entry = $line->entry ?? JournalEntry::query()->find($line->journal_entry_id);
            if ($entry && in_array($entry->status, ['posted', 'reversed'], true)) {
                throw new \LogicException('Posted journal lines cannot be deleted.');
            }
        });
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
