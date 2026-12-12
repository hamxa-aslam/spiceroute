<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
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

class SalesReturnController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly AccountingPostingService $posting, private readonly CommissionService $commissions) {}

    public function index(): JsonResponse
    {
        Gate::authorize('sales.view');

        return response()->json(SalesReturn::query()->with(['customer', 'invoice', 'items'])->latest('id')->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('sales.return');

        $data = $request->validate([
            'invoice_id' => ['nullable', 'integer', 'exists:sales_invoices,id'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'reason' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.condition' => ['required', 'string', 'in:sellable,damaged,expired'],
        ]);

        $salesReturn = DB::transaction(function () use ($data, $request) {
            $salesReturn = SalesReturn::query()->create([
                'return_no' => app(\App\Support\DocumentSequenceService::class)->next('sales_return','SRT'),
                'invoice_id' => $data['invoice_id'] ?? null,
                'customer_id' => $data['customer_id'],
                'reason' => $data['reason'] ?? null,
                'total' => 0,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            $total = 0.0;
            foreach ($data['items'] as $item) {
                $qty = (float) $item['quantity'];
                $price = (float) ($item['unit_price'] ?? 0);
                $lineTotal = round($qty * $price, 2);
                $total += $lineTotal;
                SalesReturnItem::query()->create([
                    'sales_return_id' => $salesReturn->id,
                    'variant_id' => $item['variant_id'],
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'condition' => $item['condition'],
                    'line_total' => $lineTotal,
                ]);
            }

            $salesReturn->update(['total' => round($total, 2)]);
            AuditLogger::log('sales_return.created', $salesReturn, null, $salesReturn->load('items')->toArray());

            return $salesReturn;
        });

        return response()->json(['data' => $salesReturn->load(['customer', 'invoice', 'items'])], 201);
    }

    public function confirm(Request $request, SalesReturn $salesReturn): JsonResponse
    {
        Gate::authorize('sales.return');

        if ($salesReturn->status === 'confirmed') {
            return response()->json(['data' => $salesReturn->load(['customer', 'invoice', 'items'])]);
        }
        if ($salesReturn->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Only draft returns can be confirmed.']]);
        }

        $data = $request->validate([
            'stock_location_id' => ['required', 'integer', 'exists:stock_locations,id'],
            'damaged_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
        ]);

        $location = StockLocation::query()->findOrFail($data['stock_location_id']);
        $damagedLocation = !empty($data['damaged_location_id'])
            ? StockLocation::query()->findOrFail($data['damaged_location_id'])
            : null;

        $salesReturn = DB::transaction(function () use ($salesReturn, $location, $damagedLocation, $request) {
            $salesReturn->refresh();
            if ($salesReturn->status === 'confirmed') {
                return $salesReturn;
            }

            foreach ($salesReturn->items as $item) {
                $costSnapshot = 0.0;
                if ($salesReturn->invoice_id) {
                    $invItem = \App\Models\SalesInvoiceItem::query()
                        ->where('sales_invoice_id', $salesReturn->invoice_id)
                        ->where('variant_id', $item->variant_id)
                        ->orderByDesc('id')
                        ->first();
                    $costSnapshot = (float) ($invItem?->cost_snapshot ?? 0);
                }
                if ($costSnapshot <= 0) {
                    $costSnapshot = (float) (\App\Models\InventoryBalance::query()
                        ->where('variant_id', $item->variant_id)
                        ->where('stock_location_id', $location->id)
                        ->value('average_cost') ?? 0);
                }

                if ($item->condition === 'sellable') {
                    $this->inventory->recordMovement([
                        'stock_location_id' => $location->id,
                        'variant_id' => $item->variant_id,
                        'quantity' => abs((float) $item->quantity),
                        'unit_cost' => (string) $costSnapshot,
                        'movement_type' => 'sale_return_in',
                        'reference_type' => SalesReturn::class,
                        'reference_id' => $salesReturn->id,
                        'occurred_at' => now(),
                        'created_by' => $request->user()->id,
                        'reason' => 'Sellable sales return restocked',
                    ]);
                } else {
                    $target = $damagedLocation;
                    $warehouseId = $salesReturn->invoice?->warehouse_id ?? $location->warehouse_id;
                    if (! $target) {
                        $target = StockLocation::query()
                            ->where('warehouse_id', $warehouseId)
                            ->whereIn('type', ['damaged', 'quarantine', 'expired', 'non_sellable'])
                            ->where('is_active', true)
                            ->first();
                    }
                    if (! $target) {
                        $target = StockLocation::query()->firstOrCreate(
                            ['warehouse_id' => $warehouseId, 'type' => 'damaged', 'name' => 'Damaged/Non-sellable'],
                            ['is_active' => true]
                        );
                    }
                    $this->inventory->recordMovement([
                        'stock_location_id' => $target->id,
                        'variant_id' => $item->variant_id,
                        'quantity' => abs((float) $item->quantity),
                        'unit_cost' => (string) $costSnapshot,
                        'movement_type' => 'sale_return_in',
                        'reference_type' => SalesReturn::class,
                        'reference_id' => $salesReturn->id,
                        'occurred_at' => now(),
                        'created_by' => $request->user()->id,
                        'reason' => 'Non-sellable sales return ('.$item->condition.') received to non-sellable location',
                        'meta' => ['condition' => $item->condition],
                    ]);
                }
            }

            $old = $salesReturn->toArray();
            $salesReturn->update(['status' => 'confirmed', 'returned_at' => now()]);
            AuditLogger::log('sales_return.confirmed', $salesReturn, $old, $salesReturn->fresh()->toArray());

            return $salesReturn;
        });

        $this->posting->postSalesReturnConfirmed($salesReturn, $request->user()->id);
        if ($salesReturn->invoice_id) {
            $this->commissions->syncForInvoice((int) $salesReturn->invoice_id);
        }

        return response()->json(['data' => $salesReturn->load(['customer', 'invoice', 'items'])]);
    }
}
