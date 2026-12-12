<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\StockLocation;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use App\Support\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PurchaseReturnController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly AccountingPostingService $posting) {}

    public function index(): JsonResponse
    {
        Gate::authorize('purchases.view');

        return response()->json(PurchaseReturn::query()->with(['supplier', 'purchase', 'stockLocation', 'items.variant.product'])->latest('id')->paginate(20));
    }

    public function show(PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchases.view');

        return response()->json(['data' => $purchaseReturn->load(['supplier', 'purchase', 'stockLocation', 'items.variant.product'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchases.return');
        $data = $request->validate([
            'purchase_id' => ['nullable', 'integer', 'exists:purchases,id'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'reason' => ['nullable', 'string'],
            'returned_at' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.condition' => ['nullable', 'string', 'max:50'],
        ]);

        $ret = DB::transaction(function () use ($data, $request) {
            $ret = PurchaseReturn::query()->create([
                'return_no' => app(\App\Support\DocumentSequenceService::class)->next('purchase_return','PRT'),
                'purchase_id' => $data['purchase_id'] ?? null,
                'supplier_id' => $data['supplier_id'],
                'reason' => $data['reason'] ?? null,
                'total' => 0,
                'status' => 'draft',
                'returned_at' => $data['returned_at'] ?? now(),
                'created_by' => $request->user()->id,
            ]);
            $total = 0.0;
            foreach ($data['items'] as $item) {
                $qty = (float) $item['quantity'];
                $cost = (float) $item['unit_cost'];
                $lineTotal = round($qty * $cost, 2);
                $total += $lineTotal;
                PurchaseReturnItem::query()->create([
                    'purchase_return_id' => $ret->id,
                    'variant_id' => $item['variant_id'],
                    'quantity' => $qty,
                    'unit_cost' => $cost,
                    'line_total' => $lineTotal,
                    'condition' => $item['condition'] ?? null,
                ]);
            }
            $ret->update(['total' => round($total, 2)]);
            AuditLogger::log('purchase_return.created', $ret, null, $ret->load('items')->toArray());

            return $ret;
        });

        return response()->json(['data' => $ret->load(['supplier', 'items.variant.product'])], 201);
    }

    public function confirm(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchases.return');
        if ($purchaseReturn->status === 'confirmed') {
            return response()->json(['data' => $purchaseReturn->load(['supplier', 'items.variant.product'])]);
        }
        if ($purchaseReturn->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Only draft purchase returns can be confirmed.']]);
        }
        $data = $request->validate(['stock_location_id' => ['required', 'integer', 'exists:stock_locations,id']]);
        $location = StockLocation::query()->findOrFail($data['stock_location_id']);
        if ($purchaseReturn->purchase_id) {
            $purchase = Purchase::query()->find($purchaseReturn->purchase_id);
            if ($purchase && (int) $location->warehouse_id !== (int) $purchase->warehouse_id) {
                throw ValidationException::withMessages(['stock_location_id' => ['Stock location must belong to the purchase warehouse.']]);
            }
        }

        $ret = DB::transaction(function () use ($purchaseReturn, $location, $request) {
            $purchaseReturn->refresh();
            if ($purchaseReturn->status === 'confirmed') {
                return $purchaseReturn;
            }
            foreach ($purchaseReturn->items as $item) {
                $this->inventory->recordMovement([
                    'stock_location_id' => $location->id,
                    'variant_id' => $item->variant_id,
                    'quantity' => -1 * abs((float) $item->quantity),
                    'unit_cost' => (string) $item->unit_cost,
                    'movement_type' => 'purchase_return_out',
                    'reference_type' => PurchaseReturn::class,
                    'reference_id' => $purchaseReturn->id,
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                    'reason' => 'Purchase return confirmed',
                ]);
            }
            $old = $purchaseReturn->toArray();
            $purchaseReturn->update(['status' => 'confirmed', 'stock_location_id' => $location->id]);
            AuditLogger::log('purchase_return.confirmed', $purchaseReturn, $old, $purchaseReturn->fresh()->toArray());

            return $purchaseReturn;
        });

        $this->posting->postPurchaseReturnConfirmed($ret, $request->user()->id);

        return response()->json(['data' => $ret->load(['supplier', 'stockLocation', 'items.variant.product'])]);
    }
}
