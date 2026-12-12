<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\ProductVariant;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesReturn;
use App\Models\StockLocation;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use App\Support\CommissionService;
use App\Support\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SalesInvoiceController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AccountingPostingService $posting,
        private readonly CommissionService $commissions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('sales.view');
        $search = trim((string) $request->query('search', ''));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $invoices = SalesInvoice::query()
            ->with(['customer', 'items'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
            })
            ->latest('id')
            ->paginate($perPage);

        return response()->json($invoices);
    }

    public function show(SalesInvoice $salesInvoice): JsonResponse
    {
        Gate::authorize('sales.view');

        return response()->json(['data' => $salesInvoice->load(['customer', 'items'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('sales.create');

        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'sales_order_id' => ['nullable', 'integer', 'exists:sales_orders,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'stock_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
            'salesman_id' => ['nullable', 'integer'],
            'invoice_date' => ['required', 'date'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.price_override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $hasDiscount = ((float) ($data['discount'] ?? 0)) > 0;
        foreach (($data['items'] ?? []) as $it) {
            if (((float) ($it['discount'] ?? 0)) > 0) { $hasDiscount = true; break; }
        }
        if ($hasDiscount) {
            Gate::authorize('sales.discount');
        }

        $invoice = DB::transaction(function () use ($data, $request) {
            $invoice = SalesInvoice::query()->create([
                'invoice_no' => $this->generateReference(),
                'sales_order_id' => $data['sales_order_id'] ?? null,
                'customer_id' => $data['customer_id'],
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'stock_location_id' => $data['stock_location_id'] ?? null,
                'trip_id' => $data['trip_id'] ?? null,
                'salesman_id' => $data['salesman_id'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'subtotal' => 0,
                'discount' => $data['discount'] ?? 0,
                'total' => 0,
                'paid_amount' => 0,
                'balance' => 0,
                'payment_status' => 'unpaid',
                'delivery_status' => 'pending',
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $subtotal = $this->syncItems($invoice, $data['items'], $request);
            $total = max(0, $subtotal - (float) $invoice->discount);
            $invoice->update(['subtotal' => $subtotal, 'total' => $total, 'balance' => $total]);

            AuditLogger::log('sales_invoice.created', $invoice, null, $invoice->load('items')->toArray());

            return $invoice;
        });

        return response()->json(['data' => $invoice->load(['customer', 'items'])], 201);
    }

    public function confirm(Request $request, SalesInvoice $salesInvoice): JsonResponse
    {
        Gate::authorize('sales.create');

        if ($salesInvoice->status === 'confirmed') {
            return response()->json(['data' => $salesInvoice->load(['customer', 'items'])]);
        }
        if ($salesInvoice->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Only draft invoices can be confirmed.']]);
        }

        $data = $request->validate([
            'stock_location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'credit_limit_override_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $location = StockLocation::query()->findOrFail($data['stock_location_id']);
        if ($salesInvoice->warehouse_id && (int) $location->warehouse_id !== (int) $salesInvoice->warehouse_id) {
            throw ValidationException::withMessages(['stock_location_id' => ['Stock location must belong to the invoice warehouse.']]);
        }

        $invoice = DB::transaction(function () use ($salesInvoice, $location, $request, $data) {
            $salesInvoice->refresh();
            if ($salesInvoice->status === 'confirmed') {
                return $salesInvoice;
            }

            $customer = Customer::query()->findOrFail($salesInvoice->customer_id);
            $this->enforceCreditLimit($customer, (float) $salesInvoice->total, $salesInvoice->id, $request->user(), $data['credit_limit_override_reason'] ?? null);

            foreach ($salesInvoice->items as $item) {
                $this->inventory->recordMovement([
                    'stock_location_id' => $location->id,
                    'variant_id' => $item->variant_id,
                    'quantity' => -1 * abs((float) $item->quantity),
                    'unit_cost' => (string) $item->cost_snapshot,
                    'movement_type' => 'sale_out',
                    'reference_type' => SalesInvoice::class,
                    'reference_id' => $salesInvoice->id,
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                    'reason' => 'Sales invoice confirmed',
                ]);
            }

            $old = $salesInvoice->toArray();
            $salesInvoice->update([
                'status' => 'confirmed',
                'stock_location_id' => $location->id,
                'warehouse_id' => $salesInvoice->warehouse_id ?: $location->warehouse_id,
                'balance' => $salesInvoice->total - $salesInvoice->paid_amount,
                'payment_status' => $this->paymentStatus((float) $salesInvoice->total, (float) $salesInvoice->paid_amount),
            ]);

            AuditLogger::log('sales_invoice.confirmed', $salesInvoice, $old, $salesInvoice->fresh()->toArray());

            return $salesInvoice;
        });

        $invoice->load('items');
        $this->posting->postSaleConfirmed($invoice, $request->user()->id);

        return response()->json(['data' => $invoice->load(['customer', 'items'])]);
    }

    public function updateDelivery(Request $request, SalesInvoice $salesInvoice): JsonResponse
    {
        Gate::authorize('sales.create');
        $data = $request->validate([
            'delivery_status' => ['required', 'string', 'in:pending,partially_delivered,delivered,cancelled'],
        ]);
        $old = $salesInvoice->toArray();
        $salesInvoice->update(['delivery_status' => $data['delivery_status']]);
        AuditLogger::log('sales_invoice.delivery_updated', $salesInvoice, $old, $salesInvoice->fresh()->toArray());

        return response()->json(['data' => $salesInvoice->fresh()->load(['customer', 'items'])]);
    }

    public function cancel(Request $request, SalesInvoice $salesInvoice): JsonResponse
    {
        Gate::authorize('sales.cancel');
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $result = DB::transaction(function () use ($salesInvoice, $request, $data) {
            $locked = SalesInvoice::query()->with('items')->lockForUpdate()->findOrFail($salesInvoice->id);

            if (in_array($locked->status, ['cancelled', 'void'], true)) {
                return ['invoice' => $locked, 'transitioned' => false, 'was_confirmed' => false];
            }

            if ($locked->status === 'draft') {
                $old = $locked->toArray();
                $locked->update(['status' => 'cancelled', 'delivery_status' => 'cancelled', 'balance' => 0, 'payment_status' => 'unpaid']);
                AuditLogger::log('sales_invoice.cancelled', $locked, $old, $locked->fresh()->toArray());
                return ['invoice' => $locked->fresh(), 'transitioned' => true, 'was_confirmed' => false];
            }

            if ($locked->status !== 'confirmed') {
                throw ValidationException::withMessages(['status' => ['Only draft or confirmed invoices can be cancelled.']]);
            }

            $hasConfirmedReturns = SalesReturn::query()
                ->where('invoice_id', $locked->id)
                ->where('status', 'confirmed')
                ->exists();
            if ($hasConfirmedReturns) {
                throw ValidationException::withMessages(['status' => ['Cannot cancel an invoice that has confirmed sales returns.']]);
            }

            $hasPayments = Payment::query()
                ->where('invoice_id', $locked->id)
                ->whereIn('status', ['confirmed', 'pending'])
                ->exists();
            $hasAllocations = PaymentAllocation::query()
                ->where('invoice_id', $locked->id)
                ->whereHas('payment', fn ($q) => $q->whereIn('status', ['confirmed', 'pending']))
                ->exists();
            if ($hasPayments || $hasAllocations || (float) $locked->paid_amount > 0) {
                throw ValidationException::withMessages(['status' => ['Cannot cancel an invoice with payments/allocations. Reverse payments first.']]);
            }

            $locationId = $locked->stock_location_id;
            if (! $locationId) {
                throw ValidationException::withMessages(['stock_location_id' => ['Confirmed invoice is missing stock location; cannot reverse inventory safely.']]);
            }

            foreach ($locked->items as $item) {
                $this->inventory->recordMovement([
                    'stock_location_id' => $locationId,
                    'variant_id' => $item->variant_id,
                    'quantity' => abs((float) $item->quantity),
                    'unit_cost' => (string) $item->cost_snapshot,
                    'movement_type' => 'sale_cancel_in',
                    'reference_type' => SalesInvoice::class,
                    'reference_id' => $locked->id,
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                    'reason' => 'Sales invoice cancelled: '.$data['reason'],
                ]);
            }

            $old = $locked->toArray();
            $locked->update([
                'status' => 'cancelled',
                'delivery_status' => 'cancelled',
                'balance' => 0,
                'paid_amount' => 0,
                'payment_status' => 'unpaid',
            ]);
            AuditLogger::log('sales_invoice.cancelled', $locked, $old, $locked->fresh()->toArray());

            return ['invoice' => $locked->fresh(), 'transitioned' => true, 'was_confirmed' => true];
        });

        $invoice = $result['invoice'];
        if ($result['transitioned'] && $result['was_confirmed']) {
            $this->posting->reverseSaleConfirmed($invoice, $request->user()->id, $data['reason']);
            $this->commissions->syncForInvoice($invoice->id);
        } elseif ($result['transitioned']) {
            // Draft cancellation: no sale posting existed, but ensure commission is not left dangling.
            $this->commissions->syncForInvoice($invoice->id);
        }

        return response()->json(['data' => $invoice->fresh()->load(['customer', 'items'])]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(SalesInvoice $invoice, array $items, Request $request): float
    {
        $subtotal = 0.0;
        foreach ($items as $item) {
            $variant = ProductVariant::query()->with(['product'])->findOrFail($item['variant_id']);
            $basePrice = \App\Models\ProductPrice::query()->where('variant_id', $variant->id)->latest('effective_from')->latest('id')->first();
            $qty = (float) $item['quantity'];
            $price = (float) $item['unit_price'];
            $discount = (float) ($item['discount'] ?? 0);
            $lineTotal = round(max(0, ($qty * $price) - $discount), 2);
            $subtotal += $lineTotal;

            $minPrice = (float) ($basePrice?->minimum_selling_price ?? 0);
            if ($minPrice > 0 && $price < $minPrice) {
                if (! $request->user()->hasPermission('sales.override_minimum_price')) {
                    throw ValidationException::withMessages(['items' => ['Price below minimum requires sales.override_minimum_price permission.']]);
                }
                if (empty($item['price_override_reason'])) {
                    throw ValidationException::withMessages(['items' => ['Price override reason is required when selling below minimum price.']]);
                }
            }

            $costSnapshot = $this->costSnapshot($invoice->stock_location_id, $variant->id, (float) ($basePrice?->cost_price ?? 0));

            SalesInvoiceItem::query()->create([
                'sales_invoice_id' => $invoice->id,
                'variant_id' => $variant->id,
                'product_name_snapshot' => $variant->product->name.' - '.$variant->name,
                'quantity' => $qty,
                'unit_price' => $price,
                'cost_snapshot' => $costSnapshot,
                'discount' => $discount,
                'line_total' => $lineTotal,
                'price_override_reason' => $item['price_override_reason'] ?? null,
            ]);
        }

        return round($subtotal, 2);
    }

    private function costSnapshot(?int $locationId, int $variantId, float $fallback): float
    {
        if ($locationId) {
            $balance = InventoryBalance::query()->where('stock_location_id', $locationId)->where('variant_id', $variantId)->first();
            if ($balance && (float) $balance->average_cost > 0) {
                return round((float) $balance->average_cost, 2);
            }
        }

        return round($fallback, 2);
    }

    private function enforceCreditLimit(Customer $customer, float $invoiceTotal, int $excludeInvoiceId, $user = null, ?string $overrideReason = null): void
    {
        if ($customer->credit_limit === null) {
            return; // BD-006: null means no configured limit.
        }

        $invoiced = (float) SalesInvoice::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->where('id', '!=', $excludeInvoiceId)->sum('total');
        $returns = (float) SalesReturn::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('total');
        $payments = (float) Payment::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('amount');
        $outstanding = (float) $customer->opening_balance + $invoiced - $returns - $payments;

        if (($outstanding + $invoiceTotal) > (float) $customer->credit_limit) {
            $reason = trim((string) $overrideReason);
            if ($user && $reason !== '' && $user->can('sales.credit_override')) {
                AuditLogger::log('sales.credit_limit_override', $customer, null, [
                    'customer_id' => $customer->id,
                    'credit_limit' => (float) $customer->credit_limit,
                    'outstanding' => round($outstanding, 2),
                    'invoice_total' => round($invoiceTotal, 2),
                    'reason' => $reason,
                ]);
                return;
            }
            if ($user && $user->can('sales.credit_override') && $reason === '') {
                throw ValidationException::withMessages(['credit_limit_override_reason' => ['Credit limit exceeded; override reason is required.']]);
            }
            throw ValidationException::withMessages(['customer_id' => ['Credit limit exceeded for this customer.']]);
        }
    }

    private function paymentStatus(float $total, float $paid): string
    {
        if ($paid <= 0) {
            return 'unpaid';
        }
        if ($paid + 0.005 >= $total) {
            return 'paid';
        }

        return 'partial';
    }

    private function generateReference(): string
    {
        return app(\App\Support\DocumentSequenceService::class)->next('sales_invoice','INV');
    }
}
