<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use App\Support\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StockAdjustmentController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly AccountingPostingService $postings) {}

    public function index(): JsonResponse
    {
        Gate::authorize('inventory.view');

        $adjustments = StockAdjustment::query()
            ->with(['location', 'items.variant.product'])
            ->latest('id')
            ->paginate(20);

        return response()->json($adjustments);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('inventory.adjust');

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'reference_no' => ['nullable', 'string', 'max:64', 'unique:stock_adjustments,reference_no'],
            'reason' => ['required', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.batch_no' => ['nullable', 'string', 'max:64'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.quantity' => ['required', 'numeric', 'not_in:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.reason' => ['nullable', 'string', 'max:500'],
        ]);

        $adjustment = DB::transaction(function () use ($validated, $request) {
            $adjustment = StockAdjustment::query()->create([
                'location_id' => $validated['location_id'],
                'reference_no' => $validated['reference_no'] ?? $this->generateReference(),
                'reason' => $validated['reason'],
                'status' => 'confirmed',
                'adjusted_at' => now(),
                'created_by' => $request->user()->id,
                'approved_by' => $request->user()->id,
            ]);

            $signedValue = 0.0;
            foreach ($validated['items'] as $item) {
                $qty = (float) $item['quantity'];
                $unitCost = (string) ($item['unit_cost'] ?? '0');
                $signedValue += $qty * (float) $unitCost;

                StockAdjustmentItem::query()->create([
                    'stock_adjustment_id' => $adjustment->id,
                    'variant_id' => $item['variant_id'],
                    'batch_no' => $item['batch_no'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'reason' => $item['reason'] ?? null,
                ]);

                $this->inventory->recordMovement([
                    'stock_location_id' => $adjustment->location_id,
                    'variant_id' => $item['variant_id'],
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'movement_type' => 'adjustment',
                    'reference_type' => StockAdjustment::class,
                    'reference_id' => $adjustment->id,
                    'batch_no' => $item['batch_no'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'occurred_at' => $adjustment->adjusted_at,
                    'created_by' => $request->user()->id,
                    'reason' => $item['reason'] ?? $validated['reason'],
                ]);
            }

            AuditLogger::log('stock_adjustment.confirmed', $adjustment, null, $adjustment->load('items')->toArray());
            $this->postings->postStockAdjustmentConfirmed($adjustment, $signedValue, $request->user()->id, optional($adjustment->adjusted_at)->toDateString());

            return $adjustment;
        });

        return response()->json($adjustment->load(['location', 'items.variant.product']), 201);
    }

    public function approve(Request $request, StockAdjustment $stockAdjustment): JsonResponse
    {
        Gate::authorize('inventory.adjust.approve');
        if ($stockAdjustment->status !== 'confirmed') {
            throw ValidationException::withMessages(['status' => ['Only confirmed stock adjustments can be approved.']]);
        }
        $old = $stockAdjustment->toArray();
        $stockAdjustment->update(['approved_by' => $request->user()->id]);
        $signedValue = (float) $stockAdjustment->items()->selectRaw('COALESCE(SUM(quantity * unit_cost),0) as v')->value('v');
        $this->postings->postStockAdjustmentConfirmed($stockAdjustment, $signedValue, $request->user()->id, optional($stockAdjustment->adjusted_at)->toDateString());
        AuditLogger::log('stock_adjustment.approved', $stockAdjustment, $old, $stockAdjustment->fresh()->toArray());
        return response()->json(['data' => $stockAdjustment->load(['location', 'items.variant.product'])]);
    }

    private function generateReference(): string
    {
        return app(\App\Support\DocumentSequenceService::class)->next('stock_adjustment','ADJ');
    }
}
