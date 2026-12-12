<?php

namespace App\Support;

use App\Models\BusinessSetting;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JournalService
{
    /**
     * @param  array<string, mixed>  $entryData
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function post(array $entryData, array $lines): JournalEntry
    {
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['lines' => ['A journal entry requires at least two lines.']]);
        }

        $this->assertBalanced($lines);
        $entryDate = $entryData['entry_date'] ?? now()->toDateString();
        $closedThrough = BusinessSetting::query()->where('key', 'accounting.period_closed_through')->value('value');
        if ($closedThrough && $entryDate <= $closedThrough) {
            throw ValidationException::withMessages(['entry_date' => ['Accounting period is closed through '.$closedThrough.'.']]);
        }

        return DB::transaction(function () use ($entryData, $lines, $entryDate) {
            $entry = JournalEntry::query()->create([
                'journal_no' => $entryData['journal_no'] ?? $this->generateJournalNo(),
                'entry_date' => $entryDate,
                'reference_type' => $entryData['reference_type'] ?? null,
                'reference_id' => $entryData['reference_id'] ?? null,
                'memo' => $entryData['memo'] ?? null,
                'status' => 'posted',
                'posted_by' => $entryData['posted_by'] ?? null,
                'posted_at' => now(),
                'reversal_of_id' => $entryData['reversal_of_id'] ?? null,
            ]);

            foreach ($lines as $line) {
                $debit = round((float) ($line['debit'] ?? 0), 2);
                $credit = round((float) ($line['credit'] ?? 0), 2);
                if ($debit < 0 || $credit < 0) {
                    throw ValidationException::withMessages(['lines' => ['Debit and credit must be non-negative.']]);
                }
                if ($debit > 0 && $credit > 0) {
                    throw ValidationException::withMessages(['lines' => ['A line cannot have both debit and credit.']]);
                }
                if ($debit == 0.0 && $credit == 0.0) {
                    throw ValidationException::withMessages(['lines' => ['A line must have debit or credit.']]);
                }

                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $line['account_id'],
                    'debit' => $debit,
                    'credit' => $credit,
                    'description' => $line['description'] ?? null,
                    'customer_id' => $line['customer_id'] ?? null,
                    'supplier_id' => $line['supplier_id'] ?? null,
                    'employee_id' => $line['employee_id'] ?? null,
                ]);
            }

            return $entry->load('lines.account');
        });
    }

    public function reverse(JournalEntry $entry, int $postedBy, ?string $memo = null): JournalEntry
    {
        if ($entry->status !== 'posted') {
            throw ValidationException::withMessages(['journal_entry' => ['Only posted entries can be reversed.']]);
        }

        return DB::transaction(function () use ($entry, $postedBy, $memo) {
            $entry->loadMissing('lines');

            $reversal = $this->post([
                'entry_date' => now()->toDateString(),
                'reference_type' => $entry->reference_type,
                'reference_id' => $entry->reference_id,
                'memo' => $memo ?? 'Reversal of '.$entry->journal_no,
                'posted_by' => $postedBy,
                'reversal_of_id' => $entry->id,
            ], $entry->lines->map(fn (JournalLine $line) => [
                'account_id' => $line->account_id,
                'debit' => (float) $line->credit,
                'credit' => (float) $line->debit,
                'description' => 'Reversal: '.($line->description ?? ''),
                'customer_id' => $line->customer_id,
                'supplier_id' => $line->supplier_id,
                'employee_id' => $line->employee_id,
            ])->all());

            // Mark original as reversed - bypass normal update guard by using query update.
            JournalEntry::query()->where('id', $entry->id)->update(['status' => 'reversed']);

            return $reversal->load('lines.account');
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function assertBalanced(array $lines): void
    {
        $debits = 0.0;
        $credits = 0.0;
        foreach ($lines as $line) {
            $debits += round((float) ($line['debit'] ?? 0), 2);
            $credits += round((float) ($line['credit'] ?? 0), 2);
        }
        if (round($debits - $credits, 2) !== 0.0) {
            throw ValidationException::withMessages(['lines' => ['Journal entry is not balanced: debits and credits must be equal.']]);
        }
    }

    private function generateJournalNo(): string
    {
        return 'JRN-'.now()->format('YmdHis').'-'.random_int(100, 999);
    }
}
