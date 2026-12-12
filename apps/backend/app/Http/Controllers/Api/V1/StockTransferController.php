<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryBalance;
use App\Models\StockLocation;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Support\AuditLogger;
use App\Support\DocumentSequenceService;
use App\Support\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StockTransferController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly DocumentSequenceService $sequences) {}

    public function index(): JsonResponse
    {
        Gate::authorize('inventory.view');

        $transfers = StockTransfer::query()
            ->with(['fromLocation', 'toLocation', 'items.variant.product'])
            ->latest('id')
            ->paginate(20);

        return response()->json($transfers);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('inventory.transfer');

        $validated = $request->validate([
            'from_location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'to_location_id' => ['required', 'integer', 'different:from_location_id', 'exists:stock_locations,id'],
            'reference_no' => ['nullable', 'string', 'max:64', 'unique:stock_transfers,reference_no'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.batch_no' => ['nullable', 'string', 'max:64'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $transfer = DB::transaction(function () use ($validated, $request) {
            $transfer = StockTransfer::query()->create([
                'from_location_id' => $validated['from_location_id'],
                'to_location_id' => $validated['to_location_id'],
                'reference_no' => $validated['reference_no'] ?? $this->sequences->next('stock_transfer', 'TRF'),
                'status' => 'in_transit',
                'transferred_at' => now(),
                'created_by' => $request->user()->id,
            ]);

            foreach ($validated['items'] as $item) {
                $unitCost = $this->resolveUnitCost((int) $validated['from_location_id'], (int) $item['variant_id'], $item['unit_cost'] ?? null);
                StockTransferItem::query()->create([
                    'stock_transfer_id' => $transfer->id,
                    'variant_id' => $item['variant_id'],
                    'batch_no' => $item['batch_no'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit_cost' => $unitCost,
                ]);

                // Dispatch/out only. Destination receipt is a separate step.
                $this->inventory->recordMovement([
                    'stock_location_id' => $transfer->from_location_id,
                    'variant_id' => $item['variant_id'],
                    'quantity' => -1 * abs((float) $item['quantity']),
                    'unit_cost' => (string) $unitCost,
                    'movement_type' => 'transfer_out',
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'batch_no' => $item['batch_no'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'occurred_at' => $transfer->transferred_at,
                    'created_by' => $request->user()->id,
                    'reason' => 'Stock transfer dispatched (out)',
                ]);
            }

            AuditLogger::log('stock_transfer.dispatched', $transfer, null, $transfer->load('items')->toArray());

            return $transfer;
        });

        return response()->json($transfer->load(['fromLocation', 'toLocation', 'items.variant.product']), 201);
    }

    public function receive(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        Gate::authorize('inventory.transfer');

        $transfer = DB::transaction(function () use ($stockTransfer, $request) {
            $transfer = StockTransfer::query()->with('items')->lockForUpdate()->findOrFail($stockTransfer->id);
            if ($transfer->status === 'received') {
                return $transfer;
            }
            if (! in_array($transfer->status, ['in_transit', 'confirmed', 'draft'], true)) {
                throw ValidationException::withMessages(['status' => ['Only dispatched transfers can be received.']]);
            }

            foreach ($transfer->items as $item) {
                $unitCost = $this->resolveUnitCost((int) $transfer->from_location_id, (int) $item->variant_id, $item->unit_cost);
                // If dispatch already happened under old one-step behavior (confirmed with transfer_in exists), do not double-receive.
                $alreadyReceived = \App\Models\InventoryMovement::query()
                    ->where('reference_type', StockTransfer::class)
                    ->where('reference_id', $transfer->id)
                    ->where('movement_type', 'transfer_in')
                    ->where('variant_id', $item->variant_id)
                    ->exists();
                if ($alreadyReceived) {
                    continue;
                }
                $this->inventory->recordMovement([
                    'stock_location_id' => $transfer->to_location_id,
                    'variant_id' => $item->variant_id,
                    'quantity' => abs((float) $item->quantity),
                    'unit_cost' => (string) $unitCost,
                    'movement_type' => 'transfer_in',
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'batch_no' => $item->batch_no,
                    'expiry_date' => $item->expiry_date?->toDateString(),
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                    'reason' => 'Stock transfer received (in)',
                ]);
            }

            $old = $transfer->toArray();
            $transfer->update(['status' => 'received', 'transferred_at' => $transfer->transferred_at ?? now()]);
            AuditLogger::log('stock_transfer.received', $transfer, $old, $transfer->fresh()->toArray());
            return $transfer;
        });

        return response()->json(['data' => $transfer->load(['fromLocation', 'toLocation', 'items.variant.product'])]);
    }

    private function resolveUnitCost(int $fromLocationId, int $variantId, mixed $provided): float
    {
        $cost = (float) ($provided ?? 0);
        if ($cost > 0) {
            return round($cost, 4);
        }
        $balance = InventoryBalance::query()
            ->where('stock_location_id', $fromLocationId)
            ->where('variant_id', $variantId)
            ->first();
        return round((float) ($balance?->average_cost ?? 0), 4);
    }
}