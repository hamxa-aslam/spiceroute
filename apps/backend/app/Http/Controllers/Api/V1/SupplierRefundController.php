<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PurchaseReturn;
use App\Models\SupplierRefund;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SupplierRefundController extends Controller
{
    public function __construct(private readonly AccountingPostingService $posting) {}

    public function index(): JsonResponse
    {
        Gate::authorize('payments.view');
        $refunds = SupplierRefund::query()
            ->with(['supplier', 'purchase', 'purchaseReturn', 'paymentMethod'])
            ->latest('id')
            ->paginate(20);

        return response()->json($refunds);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('payments.create');
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'purchase_id' => ['nullable', 'integer', 'exists:purchases,id'],
            'purchase_return_id' => ['nullable', 'integer', 'exists:purchase_returns,id'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:100'],
            'received_at' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'status' => ['nullable', 'string', 'in:confirmed,pending'],
        ]);

        $status = $data['status'] ?? 'confirmed';
        $refund = DB::transaction(function () use ($data, $status, $request) {
            $amount = round((float) $data['amount'], 2);

            if (! empty($data['purchase_return_id'])) {
                $ret = PurchaseReturn::query()->lockForUpdate()->findOrFail($data['purchase_return_id']);
                if ((int) $ret->supplier_id !== (int) $data['supplier_id']) {
                    throw ValidationException::withMessages(['purchase_return_id' => ['Purchase return does not belong to supplier.']]);
                }
                if ($ret->status !== 'confirmed') {
                    throw ValidationException::withMessages(['purchase_return_id' => ['Only confirmed purchase returns can receive refunds.']]);
                }
                // Return row is already locked above; summing without FOR UPDATE is PG-safe
                // and still race-protected because concurrent refunds serialize on the return lock.
                $alreadyRefunded = (float) SupplierRefund::query()
                    ->where('purchase_return_id', $ret->id)
                    ->where('status', 'confirmed')
                    ->sum('amount');
                $remaining = round((float) $ret->total - $alreadyRefunded, 2);
                if ($amount - $remaining > 0.005) {
                    throw ValidationException::withMessages(['amount' => ["Refund exceeds remaining return balance ({$remaining})."]]);
                }
            }

            $refund = SupplierRefund::query()->create([
                'refund_no' => $this->generateRefundNo(),
                'supplier_id' => $data['supplier_id'],
                'purchase_id' => $data['purchase_id'] ?? null,
                'purchase_return_id' => $data['purchase_return_id'] ?? null,
                'payment_method_id' => $data['payment_method_id'],
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'status' => $status,
                'received_at' => $data['received_at'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            AuditLogger::log('supplier_refund.created', $refund, null, $refund->toArray());
            return $refund;
        });

        if ($refund->status === 'confirmed') {
            $this->posting->postSupplierRefundConfirmed($refund, $request->user()->id);
        }

        return response()->json(['data' => $refund->load(['supplier', 'purchase', 'purchaseReturn', 'paymentMethod'])], 201);
    }

    public function reverse(Request $request, SupplierRefund $supplierRefund): JsonResponse
    {
        Gate::authorize('payments.reverse');
        if ($supplierRefund->status === 'reversed') {
            return response()->json(['data' => $supplierRefund->load(['supplier', 'purchase', 'purchaseReturn', 'paymentMethod'])]);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $refund = DB::transaction(function () use ($supplierRefund, $data) {
            $old = $supplierRefund->toArray();
            $supplierRefund->update([
                'status' => 'reversed',
                'reference' => trim(($supplierRefund->reference ? $supplierRefund->reference.' | ' : '').'Reversed: '.$data['reason']),
            ]);
            AuditLogger::log('supplier_refund.reversed', $supplierRefund, $old, $supplierRefund->fresh()->toArray());
            return $supplierRefund;
        });

        $this->posting->reverseSupplierRefund($refund, $request->user()->id, $data['reason']);
        return response()->json(['data' => $refund->load(['supplier', 'purchase', 'purchaseReturn', 'paymentMethod'])]);
    }

    private function generateRefundNo(): string
    {
        $prefix = 'SRF-'.now()->format('Ymd').'-';
        for ($i = 0; $i < 20; $i++) {
            $candidate = $prefix.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            if (! SupplierRefund::query()->where('refund_no', $candidate)->exists()) {
                return $candidate;
            }
        }
        throw new \RuntimeException('Unable to generate unique supplier refund number.');
    }
}
