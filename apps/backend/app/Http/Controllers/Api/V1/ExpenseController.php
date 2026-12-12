<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Support\AuditLogger;
use App\Support\JournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ExpenseController extends Controller
{
    public function __construct(private readonly JournalService $journals) {}

    public function index(): JsonResponse
    {
        Gate::authorize('expenses.view');

        return response()->json(Expense::query()->with(['account', 'paidFromAccount'])->latest('id')->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('expenses.create');
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'paid_from_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'category' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'expense_date' => ['required', 'date'],
            'description' => ['nullable', 'string'],
            'attachment_path' => ['nullable', 'string', 'max:255'],
        ]);

        $data['expense_no'] = app(\App\Support\DocumentSequenceService::class)->next('expense','EXP');
        $data['status'] = 'draft';
        $data['created_by'] = $request->user()->id;

        $expense = Expense::query()->create($data);
        AuditLogger::log('expense.created', $expense, null, $expense->toArray());

        return response()->json(['data' => $expense->load(['account', 'paidFromAccount'])], 201);
    }

    public function approve(Request $request, Expense $expense): JsonResponse
    {
        Gate::authorize('expenses.approve');
        if ($expense->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Only draft expenses can be approved.']]);
        }
        $old = $expense->toArray();
        $expense->update(['status' => 'approved', 'approved_by' => $request->user()->id]);
        AuditLogger::log('expense.approved', $expense, $old, $expense->fresh()->toArray());

        return response()->json(['data' => $expense->fresh()->load(['account', 'paidFromAccount'])]);
    }

    public function pay(Request $request, Expense $expense): JsonResponse
    {
        Gate::authorize('expenses.approve');
        if (! in_array($expense->status, ['draft', 'approved'], true)) {
            throw ValidationException::withMessages(['status' => ['Expense is already paid or cannot be paid.']]);
        }

        $expense = DB::transaction(function () use ($expense, $request) {
            $old = $expense->toArray();
            $expense->update([
                'status' => 'paid',
                'approved_by' => $expense->approved_by ?: $request->user()->id,
            ]);

            $this->journals->post([
                'entry_date' => $expense->expense_date->toDateString(),
                'reference_type' => Expense::class,
                'reference_id' => $expense->id,
                'memo' => 'Expense payment '.$expense->expense_no,
                'posted_by' => $request->user()->id,
            ], [
                ['account_id' => $expense->account_id, 'debit' => (float) $expense->amount, 'credit' => 0, 'description' => $expense->description],
                ['account_id' => $expense->paid_from_account_id, 'debit' => 0, 'credit' => (float) $expense->amount, 'description' => $expense->description],
            ]);

            AuditLogger::log('expense.paid', $expense, $old, $expense->fresh()->toArray());

            return $expense;
        });

        return response()->json(['data' => $expense->fresh()->load(['account', 'paidFromAccount'])]);
    }

    public function uploadAttachment(Request $request): JsonResponse
    {
        Gate::authorize('expenses.create');
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf,webp'],
        ]);
        $path = $request->file('file')->store('expense-attachments', 'public');

        return response()->json(['data' => ['path' => $path, 'url' => Storage::disk('public')->url($path)]], 201);
    }
}
