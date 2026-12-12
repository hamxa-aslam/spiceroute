<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SalesOrderController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('sales.view');

        return response()->json(SalesOrder::query()->with(['customer', 'warehouse', 'items.variant.product'])->latest('id')->paginate(20));
    }

    public function show(SalesOrder $salesOrder): JsonResponse
    {
        Gate::authorize('sales.view');

        return response()->json(['data' => $salesOrder->load(['customer', 'warehouse', 'items.variant.product', 'invoices'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('sales.create');
        $data = $this->validateData($request);
        $hasDiscount = ((float) ($data['discount'] ?? 0)) > 0;
        foreach (($data['items'] ?? []) as $it) { if (((float) ($it['discount'] ?? 0)) > 0) { $hasDiscount = true; break; } }
        if ($hasDiscount) { Gate::authorize('sales.discount'); }

        $order = DB::transaction(function () use ($data, $request) {
            $order = SalesOrder::query()->create([
                'order_no' => app(\App\Support\DocumentSequenceService::class)->next('sales_order','SO'),
                'customer_id' => $data['customer_id'],
                'warehouse_id' => $data['warehouse_id'],
                'status' => 'draft',
                'delivery_status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => 0,
                'discount' => $data['discount'] ?? 0,
                'total' => 0,
                'notes' => $data['notes'] ?? null,
                'ordered_at' => $data['ordered_at'] ?? now(),
                'created_by' => $request->user()->id,
            ]);
            $subtotal = $this->syncItems($order, $data['items']);
            $total = max(0, $subtotal - (float) $order->discount);
            $order->update(['subtotal' => $subtotal, 'total' => $total]);
            AuditLogger::log('sales_order.created', $order, null, $order->load('items')->toArray());

            return $order;
        });

        return response()->json(['data' => $order->load(['customer', 'warehouse', 'items.variant.product'])], 201);
    }

    public function confirm(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        Gate::authorize('sales.create');
        if ($salesOrder->status === 'confirmed') {
            return response()->json(['data' => $salesOrder->load(['customer', 'items'])]);
        }
        if ($salesOrder->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Only draft orders can be confirmed.']]);
        }
        // BD-007 pending: no stock reservation on order confirmation.
        $old = $salesOrder->toArray();
        $salesOrder->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        AuditLogger::log('sales_order.confirmed', $salesOrder, $old, $salesOrder->fresh()->toArray());

        return response()->json(['data' => $salesOrder->load(['customer', 'items'])]);
    }

    public function updateStatus(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        Gate::authorize('sales.create');
        $data = $request->validate([
            'status' => ['required', 'string', 'in:draft,confirmed,processing,ready_for_delivery,dispatched,delivered,partially_delivered,cancelled'],
        ]);

        $status = $data['status'];
        if ($status === 'cancelled') {
            return $this->cancel($request, $salesOrder);
        }

        $allowed = [
            'draft' => ['confirmed', 'cancelled'],
            'confirmed' => ['processing', 'ready_for_delivery', 'dispatched', 'delivered', 'partially_delivered', 'cancelled'],
            'processing' => ['ready_for_delivery', 'dispatched', 'delivered', 'partially_delivered', 'cancelled'],
            'ready_for_delivery' => ['dispatched', 'delivered', 'partially_delivered', 'cancelled'],
            'dispatched' => ['delivered', 'partially_delivered'],
            'partially_delivered' => ['delivered'],
            'delivered' => [],
            'cancelled' => [],
        ];

        $current = (string) $salesOrder->status;
        if ($status === $current) {
            return response()->json(['data' => $salesOrder->fresh(['customer', 'items'])]);
        }
        if (! in_array($status, $allowed[$current] ?? [], true)) {
            throw ValidationException::withMessages(['status' => ["Cannot change order status from {$current} to {$status}."]]);
        }

        $old = $salesOrder->toArray();
        $updates = ['status' => $status];
        if ($status === 'confirmed' && ! $salesOrder->confirmed_at) {
            $updates['confirmed_at'] = now();
        }
        // BD-007 pending: status transitions do not reserve/dispatch stock automatically.
        $salesOrder->update($updates);
        AuditLogger::log('sales_order.status_updated', $salesOrder, $old, $salesOrder->fresh()->toArray());

        return response()->json(['data' => $salesOrder->fresh(['customer', 'items'])]);
    }

    public function cancel(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        Gate::authorize('sales.create');
        if (in_array($salesOrder->status, ['cancelled'], true)) {
            return response()->json(['data' => $salesOrder]);
        }
        if ($salesOrder->invoices()->where('status', '!=', 'void')->exists()) {
            throw ValidationException::withMessages(['status' => ['Cannot cancel an order with active invoices.']]);
        }
        $old = $salesOrder->toArray();
        $salesOrder->update(['status' => 'cancelled']);
        AuditLogger::log('sales_order.cancelled', $salesOrder, $old, $salesOrder->fresh()->toArray());

        return response()->json(['data' => $salesOrder->fresh()]);
    }

    public function updateDelivery(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        Gate::authorize('sales.create');
        $data = $request->validate(['delivery_status' => ['required', 'string', 'in:pending,partially_delivered,delivered,cancelled']]);
        $old = $salesOrder->toArray();
        $salesOrder->update(['delivery_status' => $data['delivery_status']]);
        AuditLogger::log('sales_order.delivery_updated', $salesOrder, $old, $salesOrder->fresh()->toArray());

        return response()->json(['data' => $salesOrder->fresh()]);
    }

    public function convertToInvoice(Request $request, SalesOrder $salesOrder): JsonResponse
    {
        Gate::authorize('sales.create');
        if (! in_array($salesOrder->status, ['draft', 'confirmed'], true)) {
            throw ValidationException::withMessages(['status' => ['Only draft/confirmed orders can be converted to invoice.']]);
        }

        $existing = $salesOrder->invoices()->whereIn('status', ['draft', 'confirmed'])->latest('id')->first();
        if ($existing) {
            return response()->json(['data' => $existing->load(['customer', 'items'])]);
        }

        $data = $request->validate([
            'invoice_date' => ['nullable', 'date'],
            'stock_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
        ]);

        $invoice = DB::transaction(function () use ($salesOrder, $request, $data) {
            $salesOrder->loadMissing(['items.variant.product', 'items.variant.latestPrice']);
            $invoice = SalesInvoice::query()->create([
                'invoice_no' => app(\App\Support\DocumentSequenceService::class)->next('sales_invoice','INV'),
                'sales_order_id' => $salesOrder->id,
                'customer_id' => $salesOrder->customer_id,
                'warehouse_id' => $salesOrder->warehouse_id,
                'stock_location_id' => $data['stock_location_id'] ?? null,
                'invoice_date' => $data['invoice_date'] ?? now()->toDateString(),
                'subtotal' => $salesOrder->subtotal,
                'discount' => $salesOrder->discount,
                'total' => $salesOrder->total,
                'paid_amount' => 0,
                'balance' => $salesOrder->total,
                'payment_status' => 'unpaid',
                'delivery_status' => 'pending',
                'status' => 'draft',
                'created_by' => $request->user()->id,
                'notes' => 'Converted from sales order '.$salesOrder->order_no,
            ]);

            foreach ($salesOrder->items as $item) {
                $variant = $item->variant;
                $costSnapshot = (float) ($variant?->latestPrice?->cost_price ?? $item->cost_snapshot ?? 0);
                SalesInvoiceItem::query()->create([
                    'sales_invoice_id' => $invoice->id,
                    'variant_id' => $item->variant_id,
                    'product_name_snapshot' => ($variant?->product?->name ?? 'Product').($variant ? ' - '.$variant->name : ''),
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'cost_snapshot' => $costSnapshot,
                    'discount' => $item->discount,
                    'line_total' => $item->line_total,
                ]);
            }

            AuditLogger::log('sales_invoice.created_from_order', $invoice, null, $invoice->load('items')->toArray());

            return $invoice;
        });

        return response()->json(['data' => $invoice->load(['customer', 'items'])], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateData(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'ordered_at' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.price_override_reason' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(SalesOrder $order, array $items): float
    {
        $subtotal = 0.0;
        foreach ($items as $item) {
            $variant = ProductVariant::query()->findOrFail($item['variant_id']);
            $basePrice = \App\Models\ProductPrice::query()->where('variant_id', $variant->id)->latest('effective_from')->latest('id')->first();
            $qty = (float) $item['quantity'];
            $price = (float) $item['unit_price'];
            $discount = (float) ($item['discount'] ?? 0);
            $minPrice = (float) ($basePrice?->minimum_selling_price ?? 0);
            $cost = (float) ($basePrice?->cost_price ?? 0);

            if ($minPrice > 0 && $price < $minPrice) {
                Gate::authorize('sales.override_minimum_price');
                if (empty($item['price_override_reason'])) {
                    throw ValidationException::withMessages(['items' => ['Price override reason is required when below minimum selling price.']]);
                }
            }

            $lineTotal = round(max(0, ($qty * $price) - $discount), 2);
            $subtotal += $lineTotal;
            SalesOrderItem::query()->create([
                'sales_order_id' => $order->id,
                'variant_id' => $variant->id,
                'quantity' => $qty,
                'unit_price' => $price,
                'cost_snapshot' => $cost,
                'discount' => $discount,
                'line_total' => $lineTotal,
                'price_override_reason' => $item['price_override_reason'] ?? null,
            ]);
        }

        return round($subtotal, 2);
    }
}
