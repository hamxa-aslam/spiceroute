<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InventoryController extends Controller
{
    public function movements(Request $request): JsonResponse
    {
        Gate::authorize('inventory.view');

        $query = InventoryMovement::query()->with(['stockLocation', 'variant.product'])->latest('id');
        if ($request->filled('stock_location_id')) {
            $query->where('stock_location_id', $request->integer('stock_location_id'));
        }
        if ($request->filled('variant_id')) {
            $query->where('variant_id', $request->integer('variant_id'));
        }
        if ($request->filled('batch_no')) {
            $query->where('batch_no', 'like', '%'.trim((string) $request->query('batch_no')).'%');
        }
        if ($request->filled('expiry_before')) {
            $query->whereDate('expiry_date', '<=', $request->query('expiry_before'));
        }
        if ($request->filled('expiry_after')) {
            $query->whereDate('expiry_date', '>=', $request->query('expiry_after'));
        }

        return response()->json($query->paginate(50));
    }

    public function balances(Request $request): JsonResponse
    {
        Gate::authorize('inventory.view');

        $query = InventoryBalance::query()->with(['stockLocation', 'variant.product']);
        if ($request->filled('stock_location_id')) {
            $query->where('stock_location_id', $request->integer('stock_location_id'));
        }
        if ($request->filled('variant_id')) {
            $query->where('variant_id', $request->integer('variant_id'));
        }

        return response()->json(['data' => $query->get()]);
    }

    /**
     * Low-stock identification using the configurable per-variant reorder
     * level (PRD §17 low inventory). Variants without a configured reorder
     * level are not flagged.
     */
    public function lowStock(Request $request): JsonResponse
    {
        Gate::authorize('inventory.view');

        $query = InventoryBalance::query()
            ->select('inventory_balances.*')
            ->join('product_variants', 'product_variants.id', '=', 'inventory_balances.variant_id')
            ->with(['stockLocation:id,name,type,warehouse_id', 'variant:id,product_id,name,sku,reorder_level,stock_unit_id', 'variant.product:id,name,sku', 'variant.stockUnit:id,name,symbol'])
            ->whereNotNull('product_variants.reorder_level')
            ->whereColumn('inventory_balances.quantity', '<=', 'product_variants.reorder_level')
            ->when($request->filled('stock_location_id'), fn ($q) => $q->where('inventory_balances.stock_location_id', $request->integer('stock_location_id')));

        $rows = $query->get()->map(fn (InventoryBalance $balance) => [
            'id' => $balance->id,
            'stock_location_id' => $balance->stock_location_id,
            'location' => $balance->stockLocation?->name,
            'variant_id' => $balance->variant_id,
            'product' => $balance->variant?->product?->name,
            'variant' => $balance->variant?->name,
            'sku' => $balance->variant?->sku,
            'unit' => $balance->variant?->stockUnit?->symbol ?? $balance->variant?->stockUnit?->name,
            'quantity' => round((float) $balance->quantity, 3),
            'reorder_level' => round((float) $balance->variant?->reorder_level, 3),
            'shortfall' => round((float) $balance->variant?->reorder_level - (float) $balance->quantity, 3),
            'is_out_of_stock' => (float) $balance->quantity <= 0,
        ])->sortBy('shortfall')->values();

        return response()->json([
            'data' => $rows,
            'meta' => ['count' => $rows->count()],
        ]);
    }

    /**
     * Derived batch stock ledger from append-only movements (F-009).
     * Returns net quantity per location/variant/batch/expiry.
     */
    public function batchBalances(Request $request): JsonResponse
    {
        Gate::authorize('inventory.view');

        $query = InventoryMovement::query()
            ->select([
                'stock_location_id',
                'variant_id',
                'batch_no',
                'expiry_date',
                DB::raw('SUM(quantity) as quantity'),
                DB::raw('MAX(unit_cost) as last_unit_cost'),
                DB::raw('MIN(CASE WHEN quantity > 0 THEN occurred_at END) as first_inward_at'),
            ])
            ->with(['stockLocation:id,name,type,warehouse_id', 'variant:id,product_id,name,sku', 'variant.product:id,name,sku,track_batch,track_expiry'])
            ->when($request->filled('stock_location_id'), fn ($q) => $q->where('stock_location_id', $request->integer('stock_location_id')))
            ->when($request->filled('variant_id'), fn ($q) => $q->where('variant_id', $request->integer('variant_id')))
            ->when($request->filled('batch_no'), fn ($q) => $q->where('batch_no', 'like', '%'.trim((string) $request->query('batch_no')).'%'))
            ->when($request->filled('expiry_before'), fn ($q) => $q->whereDate('expiry_date', '<=', $request->query('expiry_before')))
            ->when($request->filled('only_positive', true), fn ($q) => $q->havingRaw('SUM(quantity) > 0'))
            ->groupBy('stock_location_id', 'variant_id', 'batch_no', 'expiry_date');

        // FEFO ordering: earliest expiry first, null expiry last, then batch
        $rows = $query->get()->sortBy([
            ['expiry_date', 'asc'],
            ['batch_no', 'asc'],
        ])->values()->map(function ($r) {
            $qty = round((float) $r->quantity, 3);
            $cost = round((float) ($r->last_unit_cost ?? 0), 2);
            $daysToExpiry = $r->expiry_date ? now()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($r->expiry_date), false) : null;
            return [
                'stock_location_id' => $r->stock_location_id,
                'location' => $r->stockLocation?->name,
                'location_type' => $r->stockLocation?->type,
                'variant_id' => $r->variant_id,
                'product' => $r->variant?->product?->name,
                'variant' => $r->variant?->name,
                'sku' => $r->variant?->sku,
                'batch_no' => $r->batch_no,
                'expiry_date' => $r->expiry_date?->toDateString(),
                'days_to_expiry' => $daysToExpiry,
                'quantity' => $qty,
                'last_unit_cost' => $cost,
                'value' => round($qty * $cost, 2),
                'fefo_priority' => $r->expiry_date ? 0 : 1,
                'track_batch' => (bool) ($r->variant?->product?->track_batch ?? false),
                'track_expiry' => (bool) ($r->variant?->product?->track_expiry ?? false),
            ];
        });

        // FEFO advisory: sort by expiry non-null first asc, then nulls, then oldest inward
        $fefo = $rows->sortBy(function ($r) {
            $expiryRank = $r['expiry_date'] ? $r['expiry_date'] : '9999-12-31';
            return $expiryRank.'|'.($r['batch_no'] ?? '');
        })->values();

        return response()->json([
            'data' => $fefo,
            'meta' => [
                'policy' => 'FEFO advisory (earliest expiry first). Enforcement is only applied when an outgoing movement explicitly specifies batch_no; batch-less outgoing movements remain allowed for legacy/manual flows (BD-002 proposed).',
            ],
        ]);
    }
}
