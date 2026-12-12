<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\SalesInvoice;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use App\Support\CommissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function __construct(private readonly AccountingPostingService $posting, private readonly CommissionService $commissions) {}

    public function index(): JsonResponse
    {
        Gate::authorize('payments.view');
        $payments = Payment::query()->with(['customer', 'invoice', 'allocations'])->latest('id')->paginate(20);

        return response()->json($payments);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('payments.create');

        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'invoice_id' => ['nullable', 'integer', 'exists:sales_invoices,id'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:255'],
            'received_at' => ['required', 'date'],
            'status' => ['sometimes', 'string', 'in:confirmed,pending'],
        ]);

        $payment = DB::transaction(function () use ($data, $request) {
            $status = $data['status'] ?? 'confirmed';
            $payment = Payment::query()->create([
                'payment_no' => app(\App\Support\DocumentSequenceService::class)->next('payment','PMT'),
                'customer_id' => $data['customer_id'],
                'invoice_id' => $data['invoice_id'] ?? null,
                'payment_method_id' => $data['payment_method_id'],
                'amount' => $data['amount'],
                'reference' => $data['reference'] ?? null,
                'received_at' => $data['received_at'],
                'status' => $status,
                'created_by' => $request->user()->id,
            ]);

            if (! empty($data['invoice_id'])) {
                $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($data['invoice_id']);
                if ((int) $invoice->customer_id !== (int) $data['customer_id']) {
                    throw ValidationException::withMessages(['invoice_id' => ['Invoice does not belong to customer.']]);
                }
                if ($invoice->status !== 'confirmed') {
                    throw ValidationException::withMessages(['invoice_id' => ['Payments can only be applied to confirmed invoices.']]);
                }
                $amount = round((float) $data['amount'], 2);
                $newPaid = round((float) $invoice->paid_amount + $amount, 2);
                if ($newPaid - (float) $invoice->total > 0.005) {
                    throw ValidationException::withMessages(['amount' => ['Payment exceeds invoice balance.']]);
                }

                if ($status === 'confirmed') {
                    PaymentAllocation::query()->create([
                        'payment_id' => $payment->id,
                        'invoice_id' => $invoice->id,
                        'amount' => $amount,
                    ]);

                    $balance = round(max(0, (float) $invoice->total - $newPaid), 2);
                    $invoice->update([
                        'paid_amount' => $newPaid,
                        'balance' => $balance,
                        'payment_status' => $newPaid <= 0 ? 'unpaid' : ($newPaid + 0.005 >= (float) $invoice->total ? 'paid' : 'partial'),
                    ]);
                }
            }

            AuditLogger::log('payment.created', $payment, null, $payment->toArray());

            return $payment;
        });

        if ($payment->status === 'confirmed') {
            $this->posting->postPaymentConfirmed($payment, $request->user()->id);
            $this->commissions->syncForPayment($payment->fresh(['allocations']) ?? $payment);
        }

        return response()->json(['data' => $payment->load(['customer', 'invoice', 'allocations'])], 201);
    }

    public function verify(Request $request, Payment $payment): JsonResponse
    {
        Gate::authorize('payments.verify');
        if ($payment->status === 'confirmed') {
            return response()->json(['data' => $payment->load(['customer', 'invoice', 'allocations'])]);
        }
        if ($payment->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Only pending payments can be verified.']]);
        }

        $payment = DB::transaction(function () use ($payment) {
            $old = $payment->toArray();
            $payment->update(['status' => 'confirmed']);

            if ($payment->invoice_id) {
                $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
                if ($invoice->status !== 'confirmed') {
                    throw ValidationException::withMessages(['invoice_id' => ['Payments can only be applied to confirmed invoices.']]);
                }
                $alreadyAllocated = PaymentAllocation::query()->where('payment_id', $payment->id)->where('invoice_id', $invoice->id)->exists();
                $amount = round((float) $payment->amount, 2);
                $newPaid = round((float) $invoice->paid_amount + ($alreadyAllocated ? 0 : $amount), 2);
                if (!$alreadyAllocated && $newPaid - (float) $invoice->total > 0.005) {
                    throw ValidationException::withMessages(['amount' => ['Payment exceeds invoice balance.']]);
                }
                PaymentAllocation::query()->firstOrCreate(
                    ['payment_id' => $payment->id, 'invoice_id' => $invoice->id],
                    ['amount' => $amount]
                );
                $balance = round(max(0, (float) $invoice->total - $newPaid), 2);
                $invoice->update([
                    'paid_amount' => $newPaid,
                    'balance' => $balance,
                    'payment_status' => $newPaid <= 0 ? 'unpaid' : ($newPaid + 0.005 >= (float) $invoice->total ? 'paid' : 'partial'),
                ]);
            }

            AuditLogger::log('payment.verified', $payment, $old, $payment->fresh()->toArray());

            return $payment;
        });

        $this->posting->postPaymentConfirmed($payment, $request->user()->id);
        $this->commissions->syncForPayment($payment->fresh(['allocations']) ?? $payment);

        return response()->json(['data' => $payment->load(['customer', 'invoice', 'allocations'])]);
    }

    public function reverse(Request $request, Payment $payment): JsonResponse
    {
        Gate::authorize('payments.reverse');
        if ($payment->status === 'reversed') {
            return response()->json(['data' => $payment->load(['customer', 'invoice', 'allocations'])]);
        }
        if (! in_array($payment->status, ['confirmed', 'pending'], true)) {
            throw ValidationException::withMessages(['status' => ['Payment cannot be reversed in current status.']]);
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $wasConfirmed = $payment->status === 'confirmed';
        $payment = DB::transaction(function () use ($payment, $data) {
            $old = $payment->toArray();

            if ($payment->status === 'confirmed') {
                $allocations = PaymentAllocation::query()->where('payment_id', $payment->id)->get();
                foreach ($allocations as $alloc) {
                    $invoice = SalesInvoice::query()->lockForUpdate()->find($alloc->invoice_id);
                    if ($invoice) {
                        $paid = round(max(0, (float) $invoice->paid_amount - (float) $alloc->amount), 2);
                        $balance = round(max(0, (float) $invoice->total - $paid), 2);
                        $invoice->update([
                            'paid_amount' => $paid,
                            'balance' => $balance,
                            'payment_status' => $paid <= 0 ? 'unpaid' : ($paid + 0.005 >= (float) $invoice->total ? 'paid' : 'partial'),
                        ]);
                    }
                }
            }

            $payment->update(['status' => 'reversed', 'reference' => trim(($payment->reference ? $payment->reference.' | ' : '').'Reversed: '.$data['reason'])]);
            AuditLogger::log('payment.reversed', $payment, $old, $payment->fresh()->toArray());

            return $payment;
        });

        if ($wasConfirmed) {
            $this->posting->reversePayment($payment, $request->user()->id, $data['reason']);
            $this->commissions->reverseForPayment($payment->fresh(['allocations']) ?? $payment);
        }

        return response()->json(['data' => $payment->load(['customer', 'invoice', 'allocations'])]);
    }

    public function allocate(Request $request, Payment $payment): JsonResponse
    {
        Gate::authorize('payments.create');
        if ($payment->status !== 'confirmed') {
            throw ValidationException::withMessages(['status' => ['Only confirmed payments can be allocated.']]);
        }

        $data = $request->validate([
            'invoice_id' => ['required', 'integer', 'exists:sales_invoices,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ]);

        $payment = DB::transaction(function () use ($payment, $data, $request) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $allocated = (float) PaymentAllocation::query()->where('payment_id', $payment->id)->sum('amount');
            $remaining = round((float) $payment->amount - $allocated, 2);
            $amount = round((float) $data['amount'], 2);
            if ($amount - $remaining > 0.005) {
                throw ValidationException::withMessages(['amount' => ["Allocation exceeds unallocated payment balance ({$remaining})."]]);
            }

            $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($data['invoice_id']);
            if ((int) $invoice->customer_id !== (int) $payment->customer_id) {
                throw ValidationException::withMessages(['invoice_id' => ['Invoice does not belong to payment customer.']]);
            }
            if ($invoice->status !== 'confirmed') {
                throw ValidationException::withMessages(['invoice_id' => ['Only confirmed invoices can receive allocations.']]);
            }

            $existing = PaymentAllocation::query()->where('payment_id', $payment->id)->where('invoice_id', $invoice->id)->first();
            if ($existing) {
                throw ValidationException::withMessages(['invoice_id' => ['This payment is already allocated to the selected invoice.']]);
            }

            $allocation = PaymentAllocation::query()->create([
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'amount' => $amount,
            ]);

            $paid = round((float) $invoice->paid_amount + $amount, 2);
            $balance = round(max(0, (float) $invoice->total - $paid), 2);
            $invoice->update([
                'paid_amount' => $paid,
                'balance' => $balance,
                'payment_status' => $paid <= 0 ? 'unpaid' : ($paid + 0.005 >= (float) $invoice->total ? 'paid' : 'partial'),
            ]);

            // Keep legacy single-invoice link when payment is fully allocated to one invoice.
            $newAllocated = round($allocated + $amount, 2);
            $updates = [];
            if (! $payment->invoice_id && abs($newAllocated - (float) $payment->amount) <= 0.005 && $newAllocated === $amount) {
                $updates['invoice_id'] = $invoice->id;
            }
            if ($updates) {
                $payment->update($updates);
            }

            AuditLogger::log('payment.allocated', $payment, null, [
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'amount' => $amount,
                'allocation_id' => $allocation->id,
            ]);

            return $payment->fresh(['customer', 'invoice', 'allocations']);
        });

        $this->commissions->syncForPayment($payment);

        return response()->json(['data' => $payment]);
    }
}
