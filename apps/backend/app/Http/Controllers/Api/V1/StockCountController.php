<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryBalance;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use App\Support\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StockCountController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly AccountingPostingService $postings) {}

    public function index(): JsonResponse
    {
        Gate::authorize('inventory.view');

        return response()->json(StockCount::query()->with(['location', 'items.variant.product'])->latest('id')->paginate(20));
    }

    public function show(StockCount $stockCount): JsonResponse
    {
        Gate::authorize('inventory.view');

        return response()->json(['data' => $stockCount->load(['location', 'items.variant.product'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('inventory.count');
        $data = $request->validate([
            'location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'reference_no' => ['nullable', 'string', 'max:64', 'unique:stock_counts,reference_no'],
            'counted_at' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.counted_quantity' => ['required', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $count = DB::transaction(function () use ($data, $request) {
            $count = StockCount::query()->create([
                'location_id' => $data['location_id'],
                'reference_no' => $data['reference_no'] ?? app(\App\Support\DocumentSequenceService::class)->next('stock_count','CNT'),
                'status' => 'draft',
                'counted_at' => $data['counted_at'] ?? now(),
                'created_by' => $request->user()->id,
            ]);

            foreach ($data['items'] as $item) {
                $balance = InventoryBalance::query()->where('stock_location_id', $count->location_id)->where('variant_id', $item['variant_id'])->first();
                StockCountItem::query()->create([
                    'stock_count_id' => $count->id,
                    'variant_id' => $item['variant_id'],
                    'system_quantity' => (float) ($balance?->quantity ?? 0),
                    'counted_quantity' => (float) $item['counted_quantity'],
                    'unit_cost' => (float) ($item['unit_cost'] ?? $balance?->average_cost ?? 0),
                ]);
            }

            AuditLogger::log('stock_count.created', $count, null, $count->load('items')->toArray());

            return $count;
        });

        return response()->json(['data' => $count->load(['location', 'items.variant.product'])], 201);
    }

    public function confirm(Request $request, StockCount $stockCount): JsonResponse
    {
        Gate::authorize('inventory.count');
        if ($stockCount->status === 'confirmed') {
            return response()->json(['data' => $stockCount->load(['location', 'items.variant.product'])]);
        }
        if ($stockCount->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Only draft stock counts can be confirmed.']]);
        }

        $count = DB::transaction(function () use ($stockCount, $request) {
            $stockCount->refresh();
            $signedValue = 0.0;
            foreach ($stockCount->items as $item) {
                $diff = round((float) $item->counted_quantity - (float) $item->system_quantity, 3);
                $signedValue += $diff * (float) ($item->unit_cost ?? 0);
                if (abs($diff) < 0.0005) {
                    continue;
                }
                $this->inventory->recordMovement([
                    'stock_location_id' => $stockCount->location_id,
                    'variant_id' => $item->variant_id,
                    'quantity' => $diff,
                    'unit_cost' => (string) ($item->unit_cost ?? 0),
                    'movement_type' => 'stock_count_adjustment',
                    'reference_type' => StockCount::class,
                    'reference_id' => $stockCount->id,
                    'occurred_at' => $stockCount->counted_at ?? now(),
                    'created_by' => $request->user()->id,
                    'reason' => 'Stock count confirmed',
                ]);
            }
            $old = $stockCount->toArray();
            $stockCount->update(['status' => 'confirmed']);
            AuditLogger::log('stock_count.confirmed', $stockCount, $old, $stockCount->fresh()->toArray());
            $this->postings->postStockCountConfirmed($stockCount, $signedValue, $request->user()->id, optional($stockCount->counted_at)->toDateString());

            return $stockCount;
        });

        return response()->json(['data' => $count->load(['location', 'items.variant.product'])]);
    }

    public function approve(Request $request, StockCount $stockCount): JsonResponse
    {
        Gate::authorize('inventory.adjust.approve');
        if ($stockCount->status === 'draft') {
            // Approve acts as confirm+approve for draft counts.
            return $this->confirm($request, $stockCount);
        }
        $signedValue = 0.0;
        foreach ($stockCount->items as $item) {
            $diff = round((float) $item->counted_quantity - (float) $item->system_quantity, 3);
            $signedValue += $diff * (float) ($item->unit_cost ?? 0);
        }
        $this->postings->postStockCountConfirmed($stockCount, $signedValue, $request->user()->id, optional($stockCount->counted_at)->toDateString());
        AuditLogger::log('stock_count.approved', $stockCount, $stockCount->toArray(), $stockCount->fresh()->toArray());
        return response()->json(['data' => $stockCount->load(['location', 'items.variant.product'])]);

        return response()->json(['data' => $count->load(['location', 'items.variant.product'])]);
    }
}
