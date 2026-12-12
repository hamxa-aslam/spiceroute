<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomerType;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerTypeController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('customers.view');
        return response()->json(['data' => CustomerType::query()->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('customers.update');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:customer_types,name'],
            'pricing_rule' => ['nullable', 'string', 'max:255'],
        ]);
        $type = CustomerType::query()->create($data);
        AuditLogger::log('customer_type.created', $type, null, $type->toArray());
        return response()->json(['data' => $type], 201);
    }

    public function update(Request $request, CustomerType $customerType): JsonResponse
    {
        Gate::authorize('customers.update');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', 'unique:customer_types,name,'.$customerType->id],
            'pricing_rule' => ['nullable', 'string', 'max:255'],
        ]);
        $old = $customerType->toArray();
        $customerType->update($data);
        AuditLogger::log('customer_type.updated', $customerType, $old, $customerType->fresh()->toArray());
        return response()->json(['data' => $customerType->fresh()]);
    }

    public function destroy(CustomerType $customerType): JsonResponse
    {
        Gate::authorize('customers.update');
        if ($customerType->customers()->exists()) {
            return response()->json(['message' => 'Customer type is in use and cannot be deleted.'], 422);
        }
        $old = $customerType->toArray();
        $customerType->delete();
        AuditLogger::log('customer_type.deleted', $customerType, $old, null);
        return response()->json(['message' => 'Deleted']);
    }
}