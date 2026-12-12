<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AccountTransfer;
use App\Support\AuditLogger;
use App\Support\JournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AccountTransferController extends Controller
{
    public function __construct(private readonly JournalService $journals) {}

    public function index(): JsonResponse
    {
        Gate::authorize('finance.view');

        return response()->json(AccountTransfer::query()->with(['fromAccount', 'toAccount'])->latest('id')->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('finance.manage');
        $data = $request->validate([
            'from_account_id' => ['required', 'integer', 'different:to_account_id', 'exists:accounts,id'],
            'to_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'transferred_at' => ['required', 'date'],
            'memo' => ['nullable', 'string'],
        ]);

        $transfer = DB::transaction(function () use ($data, $request) {
            $transfer = AccountTransfer::query()->create([
                'from_account_id' => $data['from_account_id'],
                'to_account_id' => $data['to_account_id'],
                'amount' => $data['amount'],
                'transferred_at' => $data['transferred_at'],
                'created_by' => $request->user()->id,
            ]);

            $this->journals->post([
                'entry_date' => date('Y-m-d', strtotime($data['transferred_at'])),
                'reference_type' => AccountTransfer::class,
                'reference_id' => $transfer->id,
                'memo' => $data['memo'] ?? 'Account transfer',
                'posted_by' => $request->user()->id,
            ], [
                ['account_id' => $data['to_account_id'], 'debit' => (float) $data['amount'], 'credit' => 0, 'description' => 'Transfer in'],
                ['account_id' => $data['from_account_id'], 'debit' => 0, 'credit' => (float) $data['amount'], 'description' => 'Transfer out'],
            ]);

            AuditLogger::log('account_transfer.created', $transfer, null, $transfer->toArray());

            return $transfer;
        });

        return response()->json(['data' => $transfer->load(['fromAccount', 'toAccount'])], 201);
    }
}
