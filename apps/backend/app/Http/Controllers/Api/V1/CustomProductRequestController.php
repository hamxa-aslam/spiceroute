<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomProductRequest;
use App\Models\CustomProductRequestItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Warehouse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CustomProductRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeView($request);

        $query = CustomProductRequest::query()->with(['customer', 'requester', 'reviewer', 'items.variant.product', 'convertedSalesOrder'])->latest('id');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($customerId = $request->query('customer_id')) {
            $query->where('customer_id', $customerId);
        }

        return response()->json($query->paginate(20));
    }

    public function show(Request $request, CustomProductRequest $customProductRequest): JsonResponse
    {
        $this->authorizeView($request);

        return response()->json(['data' => $customProductRequest->load(['customer', 'requester', 'reviewer', 'items.variant.product', 'items.product', 'convertedSalesOrder'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('sales.create');

        $data = $this->validated($request);
        $record = DB::transaction(function () use ($data, $request) {
            $record = CustomProductRequest::query()->create([
                'request_no' => app(\App\Support\DocumentSequenceService::class)->next('custom_product_request','CPR'),
                'customer_id' => $data['customer_id'] ?? null,
                'requested_by' => $data['requested_by'] ?? $request->user()->id,
                'requester_name' => $data['requester_name'] ?? null,
                'requester_phone' => $data['requester_phone'] ?? null,
                'requested_date' => $data['requested_date'],
                'required_by_date' => $data['required_by_date'] ?? null,
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
                'gps_lat' => $data['gps_lat'] ?? null,
                'gps_lng' => $data['gps_lng'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $this->syncItems($record, $data['items']);
            AuditLogger::log('custom_product_request.created', $record, null, $record->load('items')->toArray());

            return $record;
        });

        return response()->json(['data' => $record->load(['customer', 'items.variant.product'])], 201);
    }

    public function update(Request $request, CustomProductRequest $customProductRequest): JsonResponse
    {
        Gate::authorize('sales.create');
        if (in_array($customProductRequest->status, ['converted', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => ['Converted/cancelled requests cannot be edited.']]);
        }

        $data = $this->validated($request);
        $record = DB::transaction(function () use ($data, $request, $customProductRequest) {
            $old = $customProductRequest->load('items')->toArray();
            $customProductRequest->update([
                'customer_id' => $data['customer_id'] ?? null,
                'requested_by' => $data['requested_by'] ?? $customProductRequest->requested_by,
                'requester_name' => $data['requester_name'] ?? null,
                'requester_phone' => $data['requester_phone'] ?? null,
                'requested_date' => $data['requested_date'],
                'required_by_date' => $data['required_by_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'gps_lat' => $data['gps_lat'] ?? null,
                'gps_lng' => $data['gps_lng'] ?? null,
                'updated_by' => $request->user()->id,
            ]);
            $customProductRequest->items()->delete();
            $this->syncItems($customProductRequest, $data['items']);
            AuditLogger::log('custom_product_request.updated', $customProductRequest, $old, $customProductRequest->fresh()->load('items')->toArray());

            return $customProductRequest;
        });

        return response()->json(['data' => $record->load(['customer', 'items.variant.product'])]);
    }

    public function review(Request $request, CustomProductRequest $customProductRequest): JsonResponse
    {
        Gate::authorize('mobile.custom_requests.review');
        $data = $request->validate([
            'status' => ['required', 'string', 'in:approved,rejected,cancelled,pending'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($customProductRequest->status === 'converted') {
            throw ValidationException::withMessages(['status' => ['Converted request cannot be reviewed.']]);
        }

        $old = $customProductRequest->toArray();
        $customProductRequest->update([
            'status' => $data['status'],
            'review_notes' => $data['review_notes'] ?? $customProductRequest->review_notes,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'updated_by' => $request->user()->id,
        ]);
        AuditLogger::log('custom_product_request.reviewed', $customProductRequest, $old, $customProductRequest->fresh()->toArray());

        return response()->json(['data' => $customProductRequest->fresh()->load(['customer', 'items.variant.product', 'reviewer'])]);
    }

    public function convertToOrder(Request $request, CustomProductRequest $customProductRequest): JsonResponse
    {
        Gate::authorize('mobile.custom_requests.review');
        Gate::authorize('sales.create');

        if ($customProductRequest->status === 'converted' && $customProductRequest->converted_sales_order_id) {
            return response()->json(['data' => $customProductRequest->load('convertedSalesOrder')]);
        }
        if (! in_array($customProductRequest->status, ['pending', 'approved'], true)) {
            throw ValidationException::withMessages(['status' => ['Only pending/approved requests can be converted.']]);
        }

        $data = $request->validate([
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
        ]);

        $order = DB::transaction(function () use ($customProductRequest, $request, $data) {
            $customProductRequest->loadMissing('items');
            foreach ($customProductRequest->items as $item) {
                if (! $item->variant_id) {
                    throw ValidationException::withMessages(['items' => ["Item '{$item->product_name}' must be mapped to a product variant before conversion."]]);
                }
            }
            if ($customProductRequest->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => ['Request has no items to convert.']]);
            }

            $warehouseId = $data['warehouse_id'] ?? Warehouse::query()->value('id');
            if (! $warehouseId) {
                throw ValidationException::withMessages(['warehouse_id' => ['A warehouse is required to convert this request to a sales order.']]);
            }
            $order = SalesOrder::query()->create([
                'order_no' => app(\App\Support\DocumentSequenceService::class)->next('sales_order','SO'),
                'customer_id' => $customProductRequest->customer_id,
                'warehouse_id' => $warehouseId,
                'status' => 'draft',
                'delivery_status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => 0,
                'discount' => 0,
                'total' => 0,
                'notes' => 'Converted from custom product request '.$customProductRequest->request_no,
                'ordered_at' => now(),
                'created_by' => $request->user()->id,
            ]);

            $subtotal = 0.0;
            foreach ($customProductRequest->items as $item) {
                $price = round((float) ($item->requested_price ?? 0), 2);
                $qty = (float) $item->quantity;
                $lineTotal = round($qty * $price, 2);
                $subtotal += $lineTotal;
                SalesOrderItem::query()->create([
                    'sales_order_id' => $order->id,
                    'variant_id' => $item->variant_id,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'cost_snapshot' => 0,
                    'discount' => 0,
                    'line_total' => $lineTotal,
                ]);
            }
            $order->update(['subtotal' => $subtotal, 'total' => $subtotal]);

            $old = $customProductRequest->toArray();
            $customProductRequest->update([
                'status' => 'converted',
                'reviewed_by' => $customProductRequest->reviewed_by ?: $request->user()->id,
                'reviewed_at' => $customProductRequest->reviewed_at ?: now(),
                'converted_sales_order_id' => $order->id,
                'updated_by' => $request->user()->id,
            ]);
            AuditLogger::log('custom_product_request.converted', $customProductRequest, $old, $customProductRequest->fresh()->toArray());
            AuditLogger::log('sales_order.created_from_custom_request', $order, null, $order->load('items')->toArray());

            return $order;
        });

        return response()->json(['data' => $order->load(['customer', 'items.variant.product'])], 201);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'requested_by' => ['nullable', 'integer', 'exists:users,id'],
            'requester_name' => ['nullable', 'string', 'max:191'],
            'requester_phone' => ['nullable', 'string', 'max:50'],
            'requested_date' => ['required', 'date'],
            'required_by_date' => ['nullable', 'date', 'after_or_equal:requested_date'],
            'notes' => ['nullable', 'string'],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.product_name' => ['required', 'string', 'max:191'],
            'items.*.variant_name' => ['nullable', 'string', 'max:191'],
            'items.*.requested_unit' => ['nullable', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.requested_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string'],
        ]);
    }

    private function syncItems(CustomProductRequest $record, array $items): void
    {
        foreach ($items as $item) {
            CustomProductRequestItem::query()->create([
                'custom_product_request_id' => $record->id,
                'product_id' => $item['product_id'] ?? null,
                'variant_id' => $item['variant_id'] ?? null,
                'product_name' => $item['product_name'],
                'variant_name' => $item['variant_name'] ?? null,
                'requested_unit' => $item['requested_unit'] ?? null,
                'quantity' => $item['quantity'],
                'requested_price' => $item['requested_price'] ?? null,
                'notes' => $item['notes'] ?? null,
            ]);
        }
    }

    private function authorizeView(Request $request): void
    {
        $user = $request->user();
        if ($user->hasPermission('sales.view') || $user->hasPermission('mobile.custom_requests.review')) {
            return;
        }
        abort(403, 'This action is unauthorized.');
    }
}
