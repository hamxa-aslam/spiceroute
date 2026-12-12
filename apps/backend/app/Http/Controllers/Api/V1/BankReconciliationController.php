<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationLine;
use App\Models\JournalLine;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BankReconciliationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('accounting.view');
        $rows = BankReconciliation::query()
            ->with('bankAccount')
            ->withCount(['lines as unmatched_count' => fn ($q) => $q->where('match_status', 'unmatched')])
            ->when($request->filled('bank_account_id'), fn ($q) => $q->where('bank_account_id', $request->integer('bank_account_id')))
            ->latest('id')
            ->paginate(20);

        return response()->json($rows);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.manage');

        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'],
            'statement_date' => ['required', 'date'],
            'statement_ending_balance' => ['required', 'numeric'],
            'notes' => ['nullable', 'string'],
        ]);

        $bank = BankAccount::query()->findOrFail($data['bank_account_id']);
        $bookBalance = $this->computeBookBalance($bank);
        $diff = round((float) $data['statement_ending_balance'] - $bookBalance, 2);

        $rec = BankReconciliation::query()->create([
            'bank_account_id' => $bank->id,
            'statement_date' => $data['statement_date'],
            'statement_ending_balance' => $data['statement_ending_balance'],
            'book_balance' => $bookBalance,
            'difference' => $diff,
            'status' => 'draft',
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        AuditLogger::log('bank_reconciliation.created', $rec, null, $rec->toArray());

        return response()->json(['data' => $rec->load('bankAccount', 'lines')], 201);
    }

    public function show(BankReconciliation $bankReconciliation): JsonResponse
    {
        Gate::authorize('accounting.view');
        $bankReconciliation->load(['bankAccount', 'lines.matchedJournalLine.entry']);

        return response()->json([
            'data' => $bankReconciliation,
            'meta' => [
                'unmatched_count' => $bankReconciliation->lines->where('match_status', 'unmatched')->count(),
                'matched_count' => $bankReconciliation->lines->where('match_status', 'matched')->count(),
                'auto_matching' => 'NOT_IMPLEMENTED', // BD/PRD: no approved automatic matching rules
            ],
        ]);
    }

    public function addLine(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        Gate::authorize('accounting.manage');
        $this->assertDraft($bankReconciliation);

        $data = $request->validate([
            'line_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric'],
            'cleared' => ['sometimes', 'boolean'],
            'match_status' => ['sometimes', 'string', 'in:unmatched,matched,ignored'],
        ]);

        $line = $bankReconciliation->lines()->create([
            'line_date' => $data['line_date'] ?? null,
            'description' => $data['description'] ?? null,
            'reference' => $data['reference'] ?? null,
            'amount' => $data['amount'],
            'cleared' => (bool) ($data['cleared'] ?? false),
            'match_status' => $data['match_status'] ?? 'unmatched',
            'source_type' => 'manual',
        ]);

        $this->recalcDifference($bankReconciliation);

        return response()->json(['data' => $line], 201);
    }

    public function importStatement(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        Gate::authorize('accounting.manage');
        $this->assertDraft($bankReconciliation);

        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt'],
        ]);

        $handle = fopen($data['file']->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => ['Unable to read CSV file.']]);
        }

        $header = null;
        $created = 0;
        $skipped = 0;
        while (($row = fgetcsv($handle)) !== false) {
            if ($header === null) {
                $lower = array_map(fn ($v) => strtolower(trim((string) $v)), $row);
                if (in_array('amount', $lower, true) || in_array('date', $lower, true)) {
                    $header = $lower;
                    continue;
                }
                // No header; assume date,description,reference,amount
                $header = ['date', 'description', 'reference', 'amount'];
            } else {
                $lower = $header;
            }

            $assoc = [];
            foreach ($lower as $i => $key) {
                $assoc[$key] = $row[$i] ?? null;
            }
            // Support first row when no header detected
            if (! isset($assoc['amount']) && count($row) >= 2) {
                $assoc = ['date' => $row[0] ?? null, 'description' => $row[1] ?? null, 'reference' => $row[2] ?? null, 'amount' => $row[3] ?? $row[2] ?? null];
            }
            $amountRaw = $assoc['amount'] ?? null;
            if ($amountRaw === null || $amountRaw === '') {
                $skipped++;
                continue;
            }
            $amount = (float) str_replace([',', ' '], '', (string) $amountRaw);
            $date = ! empty($assoc['date']) ? date('Y-m-d', strtotime((string) $assoc['date'])) : null;
            $description = isset($assoc['description']) ? trim((string) $assoc['description']) : null;
            $reference = isset($assoc['reference']) ? trim((string) $assoc['reference']) : null;
            $hash = hash('sha256', implode('|', [$bankReconciliation->id, $date, $description, $reference, number_format($amount, 2, '.', '')]));

            $exists = $bankReconciliation->lines()->where('statement_hash', $hash)->exists();
            if ($exists) {
                $skipped++;
                continue;
            }

            $bankReconciliation->lines()->create([
                'line_date' => $date,
                'description' => $description ?: null,
                'reference' => $reference ?: null,
                'amount' => $amount,
                'cleared' => false,
                'match_status' => 'unmatched',
                'source_type' => 'bank_statement_import',
                'statement_hash' => $hash,
            ]);
            $created++;
        }
        fclose($handle);

        $this->recalcDifference($bankReconciliation->fresh());
        AuditLogger::log('bank_reconciliation.statement_imported', $bankReconciliation, null, ['created' => $created, 'skipped' => $skipped]);

        return response()->json(['data' => ['created' => $created, 'skipped' => $skipped]]);
    }

    public function candidates(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        Gate::authorize('accounting.view');
        $bank = $bankReconciliation->bankAccount;
        if (! $bank->account_id) {
            return response()->json(['data' => []]);
        }

        $alreadyMatched = $bankReconciliation->lines()->whereNotNull('matched_journal_line_id')->pluck('matched_journal_line_id');

        $candidates = JournalLine::query()
            ->with(['entry:id,journal_no,entry_date,memo,status'])
            ->where('account_id', $bank->account_id)
            ->whereHas('entry', fn ($q) => $q->where('status', 'posted'))
            ->when($alreadyMatched->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $alreadyMatched))
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (JournalLine $l) => [
                'journal_line_id' => $l->id,
                'journal_entry_id' => $l->journal_entry_id,
                'journal_no' => $l->entry?->journal_no,
                'entry_date' => $l->entry?->entry_date?->toDateString(),
                'memo' => $l->entry?->memo,
                'description' => $l->description,
                'debit' => (float) $l->debit,
                'credit' => (float) $l->credit,
                'signed_amount' => round((float) $l->debit - (float) $l->credit, 2),
            ])
            ->values();

        return response()->json(['data' => $candidates]);
    }

    public function matchLine(Request $request, BankReconciliation $bankReconciliation, BankReconciliationLine $line): JsonResponse
    {
        Gate::authorize('accounting.manage');
        $this->assertDraft($bankReconciliation);
        abort_unless($line->bank_reconciliation_id === $bankReconciliation->id, 404);

        $data = $request->validate([
            'journal_line_id' => ['required', 'integer', 'exists:journal_lines,id'],
            'cleared' => ['sometimes', 'boolean'],
        ]);

        $journalLine = JournalLine::query()->with('entry')->findOrFail($data['journal_line_id']);
        $bank = $bankReconciliation->bankAccount;
        if ((int) $journalLine->account_id !== (int) $bank->account_id) {
            throw ValidationException::withMessages(['journal_line_id' => ['Journal line does not belong to the selected bank account ledger.']]);
        }

        $line->update([
            'matched_journal_line_id' => $journalLine->id,
            'match_status' => 'matched',
            'cleared' => (bool) ($data['cleared'] ?? true),
        ]);
        $this->recalcDifference($bankReconciliation->fresh());

        return response()->json(['data' => $line->fresh('matchedJournalLine.entry')]);
    }

    public function unmatchLine(Request $request, BankReconciliation $bankReconciliation, BankReconciliationLine $line): JsonResponse
    {
        Gate::authorize('accounting.manage');
        $this->assertDraft($bankReconciliation);
        abort_unless($line->bank_reconciliation_id === $bankReconciliation->id, 404);

        $line->update(['matched_journal_line_id' => null, 'match_status' => 'unmatched']);
        $this->recalcDifference($bankReconciliation->fresh());

        return response()->json(['data' => $line->fresh()]);
    }

    public function updateLine(Request $request, BankReconciliation $bankReconciliation, BankReconciliationLine $line): JsonResponse
    {
        Gate::authorize('accounting.manage');
        $this->assertDraft($bankReconciliation);
        abort_unless($line->bank_reconciliation_id === $bankReconciliation->id, 404);

        $data = $request->validate([
            'cleared' => ['sometimes', 'boolean'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'amount' => ['sometimes', 'numeric'],
            'match_status' => ['sometimes', 'string', 'in:unmatched,matched,ignored'],
        ]);
        $line->update($data);
        $this->recalcDifference($bankReconciliation->fresh());

        return response()->json(['data' => $line->fresh('matchedJournalLine.entry')]);
    }

    public function finalize(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        Gate::authorize('accounting.manage');
        if ($bankReconciliation->status === 'reconciled') {
            return response()->json(['data' => $bankReconciliation->load('lines')]);
        }

        $unmatched = $bankReconciliation->lines()->where('match_status', 'unmatched')->count();
        $force = $request->boolean('force');
        if ($unmatched > 0 && ! $force) {
            throw ValidationException::withMessages([
                'reconciliation' => ["Reconciliation has {$unmatched} unmatched line(s). Match/ignore them or pass force=true to finalize with documented unmatched items."],
            ]);
        }

        $bankReconciliation->update([
            'status' => 'reconciled',
            'reconciled_by' => $request->user()->id,
            'reconciled_at' => now(),
        ]);
        AuditLogger::log('bank_reconciliation.finalized', $bankReconciliation, null, $bankReconciliation->fresh()->toArray() + ['unmatched_at_finalize' => $unmatched, 'forced' => $force]);

        return response()->json(['data' => $bankReconciliation->fresh()->load('lines')]);
    }

    private function computeBookBalance(BankAccount $bank): float
    {
        $postedNet = 0.0;
        if ($bank->account_id) {
            $postedNet = (float) JournalLine::query()
                ->where('account_id', $bank->account_id)
                ->whereHas('entry', fn ($q) => $q->where('status', 'posted'))
                ->selectRaw('COALESCE(SUM(debit - credit),0) as net')
                ->value('net');
        }

        return round((float) $bank->opening_balance + $postedNet, 2);
    }

    private function recalcDifference(BankReconciliation $rec): void
    {
        $clearedSum = (float) $rec->lines()->where('cleared', true)->sum('amount');
        $adjustedBook = round((float) $rec->book_balance + $clearedSum, 2);
        $diff = round((float) $rec->statement_ending_balance - $adjustedBook, 2);
        $rec->update(['difference' => $diff]);
    }

    private function assertDraft(BankReconciliation $rec): void
    {
        if ($rec->status === 'reconciled') {
            throw ValidationException::withMessages(['reconciliation' => ['Reconciliation already completed.']]);
        }
    }
}
