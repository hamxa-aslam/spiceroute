<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SupplierController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('suppliers.view');
        $search = trim((string) $request->query('search', ''));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $suppliers = Supplier::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate($perPage);
        $suppliers->getCollection()->transform(fn (Supplier $s) => $this->withBalance($s));

        return response()->json($suppliers);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('suppliers.create');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $data['created_by'] = $request->user()->id;
        $supplier = Supplier::query()->create($data);
        AuditLogger::log('supplier.created', $supplier, null, $supplier->toArray());

        return response()->json(['data' => $this->withBalance($supplier)], 201);
    }

    public function show(Supplier $supplier): JsonResponse
    {
        Gate::authorize('suppliers.view');

        return response()->json(['data' => $this->withBalance($supplier)]);
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        Gate::authorize('suppliers.update');
        $old = $supplier->toArray();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'opening_balance' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $supplier->update($data);
        AuditLogger::log('supplier.updated', $supplier, $old, $supplier->fresh()->toArray());

        return response()->json(['data' => $this->withBalance($supplier->fresh())]);
    }

    /**
     * BD-011: outstanding balance is ledger-derived, never independently editable.
     *
     * @return array<string, mixed>
     */
    private function withBalance(Supplier $supplier): array
    {
        $purchases = (float) Purchase::query()->where('supplier_id', $supplier->id)->where('status', 'confirmed')->sum('total');
        $returns = (float) PurchaseReturn::query()->where('supplier_id', $supplier->id)->where('status', 'confirmed')->sum('total');
        $payments = (float) SupplierPayment::query()->where('supplier_id', $supplier->id)->where('status', 'confirmed')->sum('amount');
        $refunds = (float) \App\Models\SupplierRefund::query()->where('supplier_id', $supplier->id)->where('status', 'confirmed')->sum('amount');
        $opening = (float) $supplier->opening_balance;
        $outstanding = round($opening + $purchases - $returns - $payments + $refunds, 2);

        return array_merge($supplier->toArray(), [
            'outstanding_balance' => $outstanding,
            'ledger_summary' => [
                'opening_balance' => round($opening, 2),
                'purchases_total' => round($purchases, 2),
                'purchase_returns_total' => round($returns, 2),
                'payments_total' => round($payments, 2),
                'refunds_total' => round($refunds, 2),
            ],
        ]);
    }
}
