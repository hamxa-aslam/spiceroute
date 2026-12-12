<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('customers.view');
        $search = trim((string) $request->query('search', ''));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $customers = Customer::query()
            ->with('type')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('business_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate($perPage);
        $customers->getCollection()->transform(fn (Customer $c) => $this->withBalance($c));

        return response()->json($customers);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('customers.create');
        $data = $request->validate([
            'customer_type_id' => ['nullable', 'integer', 'exists:customer_types,id'],
            'name' => ['required', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'is_distributor' => ['sometimes', 'boolean'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $data['created_by'] = $request->user()->id;
        $customer = Customer::query()->create($data);
        AuditLogger::log('customer.created', $customer, null, $customer->toArray());

        return response()->json(['data' => $this->withBalance($customer)], 201);
    }

    public function show(Customer $customer): JsonResponse
    {
        Gate::authorize('customers.view');

        return response()->json(['data' => $this->withBalance($customer->load('type'))]);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        Gate::authorize('customers.update');
        $old = $customer->toArray();
        $data = $request->validate([
            'customer_type_id' => ['nullable', 'integer', 'exists:customer_types,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'is_distributor' => ['sometimes', 'boolean'],
            'opening_balance' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $customer->update($data);
        AuditLogger::log('customer.updated', $customer, $old, $customer->fresh()->toArray());

        return response()->json(['data' => $this->withBalance($customer->fresh()->load('type'))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function withBalance(Customer $customer): array
    {
        $invoiced = (float) SalesInvoice::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('total');
        $returns = (float) SalesReturn::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('total');
        $payments = (float) Payment::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('amount');
        $opening = (float) $customer->opening_balance;
        $outstanding = round($opening + $invoiced - $returns - $payments, 2);

        return array_merge($customer->toArray(), [
            'outstanding_balance' => $outstanding,
            'ledger_summary' => [
                'opening_balance' => round($opening, 2),
                'invoiced_total' => round($invoiced, 2),
                'returns_total' => round($returns, 2),
                'payments_total' => round($payments, 2),
            ],
        ]);
    }
}
