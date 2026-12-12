<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('accounting.view');
        $search = trim((string) $request->query('search', ''));
        $accounts = Account::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
            ->orderBy('code')->get();

        return response()->json(['data' => $accounts]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:accounts,code'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:asset,liability,equity,income,expense'],
            'parent_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'is_system' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $account = Account::query()->create($data);
        AuditLogger::log('account.created', $account, null, $account->toArray());

        return response()->json(['data' => $account], 201);
    }

    public function update(Request $request, Account $account): JsonResponse
    {
        Gate::authorize('accounting.manage');
        if ($account->is_system) {
            return response()->json(['message' => 'System accounts cannot be modified.'], 422);
        }
        $old = $account->toArray();
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:32', 'unique:accounts,code,'.$account->id],
            'name' => ['sometimes', 'string', 'max:255'],
            'type' => ['sometimes', 'string', 'in:asset,liability,equity,income,expense'],
            'parent_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $account->update($data);
        AuditLogger::log('account.updated', $account, $old, $account->fresh()->toArray());

        return response()->json(['data' => $account->fresh()]);
    }
}
