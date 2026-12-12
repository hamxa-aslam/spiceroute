<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\SupplierPayment;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SupplierPaymentController extends Controller
{
    public function __construct(private readonly AccountingPostingService $posting) {}
    public function index(): JsonResponse
    {
        Gate::authorize('payments.view');
        $payments = SupplierPayment::query()
            ->with(['supplier', 'purchase', 'paymentMethod'])
            ->latest('id')
            ->paginate(20);

        return response()->json($payments);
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
            'reference' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['required', 'date'],
            'status' => ['sometimes', 'string', 'in:confirmed,pending'],
        ]);

        $data['payment_no'] = $data['payment_no'] ?? (app(\App\Support\DocumentSequenceService::class)->next('supplier_payment','SPM'));
        $data['created_by'] = $request->user()->id;
        $data['status'] = $data['status'] ?? 'confirmed';

        $payment = DB::transaction(function () use ($data, $request) {
            $purchase = null;
            if (!empty($data['purchase_id'])) {
                $purchase = Purchase::query()->lockForUpdate()->findOrFail($data['purchase_id']);
                if ((int) $purchase->supplier_id !== (int) $data['supplier_id']) {
                    throw ValidationException::withMessages(['purchase_id' => ['Purchase does not belong to supplier.']]);
                }
                if ($purchase->status !== 'confirmed') {
                    throw ValidationException::withMessages(['purchase_id' => ['Payments can only be applied to confirmed purchases.']]);
                }
                $amount = round((float) $data['amount'], 2);
                $newPaid = round((float) $purchase->paid_amount + $amount, 2);
                if ($newPaid - (float) $purchase->total > 0.005) {
                    throw ValidationException::withMessages(['amount' => ['Supplier payment exceeds purchase balance.']]);
                }
            }

            $payment = SupplierPayment::query()->create($data);
            AuditLogger::log('supplier_payment.created', $payment, null, $payment->toArray());

            if ($purchase && $payment->status === 'confirmed') {
                $newPaid = round((float) $purchase->paid_amount + (float) $payment->amount, 2);
                $balance = round(max(0, (float) $purchase->total - $newPaid), 2);
                $purchase->update([
                    'paid_amount' => $newPaid,
                    'balance' => $balance,
                    'payment_status' => $newPaid <= 0 ? 'unpaid' : ($newPaid + 0.005 >= (float) $purchase->total ? 'paid' : 'partial'),
                ]);
            }

            return $payment;
        });

        if ($payment->status === 'confirmed') {
            $this->posting->postSupplierPaymentConfirmed($payment, $request->user()->id);
        }

        return response()->json(['data' => $payment->load(['supplier', 'purchase', 'paymentMethod'])], 201);
    }
}
