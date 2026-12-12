<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Support\AuditLogger;
use App\Support\JournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class JournalEntryController extends Controller
{
    public function __construct(private readonly JournalService $journals) {}

    public function index(): JsonResponse
    {
        Gate::authorize('accounting.view');

        return response()->json(JournalEntry::query()->with('lines.account')->latest('id')->paginate(20));
    }

    public function show(JournalEntry $journalEntry): JsonResponse
    {
        Gate::authorize('accounting.view');

        return response()->json(['data' => $journalEntry->load('lines.account')]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.post');
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'reference_type' => ['nullable', 'string', 'max:255'],
            'reference_id' => ['nullable', 'integer'],
            'memo' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounts,id'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.description' => ['nullable', 'string'],
            'lines.*.customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'lines.*.supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'lines.*.employee_id' => ['nullable', 'integer', 'exists:employees,id'],
        ]);

        $entry = $this->journals->post([
            'entry_date' => $data['entry_date'],
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id' => $data['reference_id'] ?? null,
            'memo' => $data['memo'] ?? null,
            'posted_by' => $request->user()->id,
        ], $data['lines']);

        AuditLogger::log('journal_entry.posted', $entry, null, $entry->toArray());

        return response()->json(['data' => $entry], 201);
    }

    public function reverse(Request $request, JournalEntry $journalEntry): JsonResponse
    {
        Gate::authorize('accounting.post');
        $data = $request->validate(['memo' => ['nullable', 'string', 'max:1000']]);
        $reversal = $this->journals->reverse($journalEntry, $request->user()->id, $data['memo'] ?? null);
        AuditLogger::log('journal_entry.reversed', $journalEntry, ['status' => 'posted'], ['status' => 'reversed', 'reversal_id' => $reversal->id]);

        return response()->json(['data' => $reversal], 201);
    }
}
