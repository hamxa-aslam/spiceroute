<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BankAccountController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('finance.view');

        return response()->json(['data' => BankAccount::query()->with('account')->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('finance.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $account = BankAccount::query()->create($data);
        AuditLogger::log('bank_account.created', $account, null, $account->toArray());

        return response()->json(['data' => $account->load('account')], 201);
    }
}
