<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CashAccount;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CashAccountController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('finance.view');

        return response()->json(['data' => CashAccount::query()->with('account')->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('finance.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $account = CashAccount::query()->create($data);
        AuditLogger::log('cash_account.created', $account, null, $account->toArray());

        return response()->json(['data' => $account->load('account')], 201);
    }
}
