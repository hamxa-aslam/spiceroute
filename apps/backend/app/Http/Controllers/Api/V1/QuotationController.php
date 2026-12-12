<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Warehouse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class QuotationController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('sales.view');

        return response()->json(Quotation::query()->with(['customer', 'warehouse', 'items.variant.product'])->latest('id')->paginate(20));
    }

    public function show(Quotation $quotation): JsonResponse
    {
        Gate::authorize('sales.view');

        return response()->json(['data' => $quotation->load(['customer', 'warehouse', 'items.variant.product', 'convertedSalesOrder'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('sales.create');
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'quote_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quote_date'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.price_override_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $quote = DB::transaction(function () use ($data, $request) {
            $quote = Quotation::query()->create([
                'quote_no' => app(\App\Support\DocumentSequenceService::class)->next('quotation','QT'),
                'customer_id' => $data['customer_id'],
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'status' => 'draft',
                'quote_date' => $data['quote_date'],
                'valid_until' => $data['valid_until'] ?? null,
                'subtotal' => 0,
                'discount' => $data['discount'] ?? 0,
                'total' => 0,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $subtotal = 0.0;
            foreach ($data['items'] as $item) {
                $variant = \App\Models\ProductVariant::query()->findOrFail($item['variant_id']);
                $basePrice = \App\Models\ProductPrice::query()->where('variant_id', $variant->id)->latest('effective_from')->latest('id')->first();
                $qty = (float) $item['quantity'];
                $price = (float) $item['unit_price'];
                $discount = (float) ($item['discount'] ?? 0);
                $minPrice = (float) ($basePrice?->minimum_selling_price ?? 0);
                if ($minPrice > 0 && $price < $minPrice) {
                    Gate::authorize('sales.override_minimum_price');
                    if (empty($item['price_override_reason'])) {
                        throw ValidationException::withMessages(['items' => ['Price override reason is required when below minimum selling price.']]);
                    }
                }
                $lineTotal = round(max(0, ($qty * $price) - $discount), 2);
                $subtotal += $lineTotal;
                QuotationItem::query()->create([
                    'quotation_id' => $quote->id,
                    'variant_id' => $item['variant_id'],
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'discount' => $discount,
                    'line_total' => $lineTotal,
                ]);
            }
            $total = max(0, $subtotal - (float) $quote->discount);
            $quote->update(['subtotal' => $subtotal, 'total' => $total]);
            AuditLogger::log('quotation.created', $quote, null, $quote->load('items')->toArray());

            return $quote;
        });

        return response()->json(['data' => $quote->load(['customer', 'items.variant.product'])], 201);
    }

    public function updateStatus(Request $request, Quotation $quotation): JsonResponse
    {
        Gate::authorize('sales.create');
        $data = $request->validate(['status' => ['required', 'string', 'in:draft,sent,accepted,rejected,expired']]);
        if ($quotation->status === 'converted') {
            throw ValidationException::withMessages(['status' => ['Converted quotation cannot be changed.']]);
        }
        $old = $quotation->toArray();
        $quotation->update(['status' => $data['status']]);
        AuditLogger::log('quotation.status_updated', $quotation, $old, $quotation->fresh()->toArray());

        return response()->json(['data' => $quotation->fresh()]);
    }

    public function convertToOrder(Request $request, Quotation $quotation): JsonResponse
    {
        Gate::authorize('sales.create');
        if ($quotation->status === 'converted' && $quotation->converted_sales_order_id) {
            return response()->json(['data' => $quotation->load('convertedSalesOrder')]);
        }
        if (! in_array($quotation->status, ['draft', 'sent', 'accepted'], true)) {
            throw ValidationException::withMessages(['status' => ['Only draft/sent/accepted quotations can be converted.']]);
        }

        $order = DB::transaction(function () use ($quotation, $request) {
            $order = SalesOrder::query()->create([
                'order_no' => app(\App\Support\DocumentSequenceService::class)->next('sales_order','SO'),
                'customer_id' => $quotation->customer_id,
                'warehouse_id' => $quotation->warehouse_id ?? Warehouse::query()->value('id'),
                'status' => 'draft',
                'delivery_status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => $quotation->subtotal,
                'discount' => $quotation->discount,
                'total' => $quotation->total,
                'notes' => 'Converted from quotation '.$quotation->quote_no,
                'ordered_at' => now(),
                'created_by' => $request->user()->id,
            ]);
            foreach ($quotation->items as $item) {
                SalesOrderItem::query()->create([
                    'sales_order_id' => $order->id,
                    'variant_id' => $item->variant_id,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'cost_snapshot' => 0,
                    'discount' => $item->discount,
                    'line_total' => $item->line_total,
                ]);
            }
            $old = $quotation->toArray();
            $quotation->update(['status' => 'converted', 'converted_sales_order_id' => $order->id]);
            AuditLogger::log('quotation.converted', $quotation, $old, $quotation->fresh()->toArray());
            AuditLogger::log('sales_order.created_from_quotation', $order, null, $order->load('items')->toArray());

            return $order;
        });

        return response()->json(['data' => $order->load(['customer', 'items.variant.product'])], 201);
    }
}
