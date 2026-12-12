<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Commission;
use App\Models\InventoryBalance;
use App\Models\LoadingSheetItem;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\StockLocation;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\TripReturnVerification;
use App\Support\AuditLogger;
use App\Support\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TripReturnVerificationController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Trip $trip): JsonResponse
    {
        Gate::authorize('trips.create');

        $rows = TripReturnVerification::query()
            ->with(['variant.product', 'sellableLocation', 'nonSellableLocation'])
            ->where('trip_id', $trip->id)
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $rows, 'summary' => $this->summary($trip)]);
    }

    public function store(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('trips.settle');
        if ($trip->status === 'settled') {
            throw ValidationException::withMessages(['trip' => ['Trip is already settled.']]);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.batch_no' => ['nullable', 'string', 'max:64'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.loaded_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.sold_qty' => ['required', 'numeric', 'min:0'],
            'items.*.sellable_returned_qty' => ['required', 'numeric', 'min:0'],
            'items.*.damaged_returned_qty' => ['required', 'numeric', 'min:0'],
            'items.*.expired_returned_qty' => ['required', 'numeric', 'min:0'],
            'items.*.missing_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.sellable_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
            'items.*.non_sellable_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
            'items.*.notes' => ['nullable', 'string'],
        ]);

        $rows = DB::transaction(function () use ($trip, $data, $request) {
            // Replace draft rows only; verified rows are immutable evidence.
            TripReturnVerification::query()->where('trip_id', $trip->id)->where('status', 'draft')->delete();
            $created = [];
            foreach ($data['items'] as $item) {
                $loaded = $item['loaded_qty'] ?? $this->loadedQty($trip, (int) $item['variant_id'], $item['batch_no'] ?? null, $item['expiry_date'] ?? null);
                $sold = (float) $item['sold_qty'];
                $sellable = (float) $item['sellable_returned_qty'];
                $damaged = (float) $item['damaged_returned_qty'];
                $expired = (float) $item['expired_returned_qty'];
                $missing = array_key_exists('missing_qty', $item) && $item['missing_qty'] !== null
                    ? (float) $item['missing_qty']
                    : round($loaded - $sold - $sellable - $damaged - $expired, 3);

                $accounted = round($sold + $sellable + $damaged + $expired + $missing, 3);
                if (abs($accounted - round((float) $loaded, 3)) > 0.01) {
                    throw ValidationException::withMessages(['items' => ["Variant {$item['variant_id']} does not reconcile: loaded {$loaded} != sold+returned+missing {$accounted}."]]);
                }
                if ($missing < -0.0005) {
                    throw ValidationException::withMessages(['items' => ["Variant {$item['variant_id']} has negative missing quantity."]]);
                }

                $created[] = TripReturnVerification::query()->create([
                    'trip_id' => $trip->id,
                    'variant_id' => $item['variant_id'],
                    'batch_no' => $item['batch_no'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'loaded_qty' => $loaded,
                    'sold_qty' => $sold,
                    'sellable_returned_qty' => $sellable,
                    'damaged_returned_qty' => $damaged,
                    'expired_returned_qty' => $expired,
                    'missing_qty' => $missing,
                    'status' => 'draft',
                    'sellable_location_id' => $item['sellable_location_id'] ?? null,
                    'non_sellable_location_id' => $item['non_sellable_location_id'] ?? null,
                    'notes' => $item['notes'] ?? null,
                    'created_by' => $request->user()->id,
                ]);
            }
            return $created;
        });

        AuditLogger::log('trip.return_verification_saved', $trip, null, ['count' => count($rows)]);

        return response()->json(['data' => $rows, 'summary' => $this->summary($trip->fresh())], 201);
    }

    public function verify(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('trips.settle');
        $data = $request->validate([
            'sellable_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
            'non_sellable_location_id' => ['nullable', 'integer', 'exists:stock_locations,id'],
        ]);

        $rows = TripReturnVerification::query()->where('trip_id', $trip->id)->where('status', 'draft')->get();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['verification' => ['No draft return verification rows to verify.']]);
        }

        $result = DB::transaction(function () use ($trip, $rows, $request, $data) {
            $vehicleLocation = $this->resolveVehicleLocation($trip);
            foreach ($rows as $row) {
                $sellableLocationId = $row->sellable_location_id ?: ($data['sellable_location_id'] ?? null);
                $nonSellableLocationId = $row->non_sellable_location_id ?: ($data['non_sellable_location_id'] ?? null);

                $sellableQty = (float) $row->sellable_returned_qty;
                $damagedQty = (float) $row->damaged_returned_qty + (float) $row->expired_returned_qty;
                $unitCost = (float) (InventoryBalance::query()->where('stock_location_id', $vehicleLocation->id)->where('variant_id', $row->variant_id)->value('average_cost') ?? 0);

                if ($sellableQty > 0 && ! $sellableLocationId) {
                    throw ValidationException::withMessages(['sellable_location_id' => ['Sellable return location is required when sellable quantity is returned.']]);
                }
                if ($damagedQty > 0 && ! $nonSellableLocationId) {
                    throw ValidationException::withMessages(['non_sellable_location_id' => ['Damaged/expired return location is required when non-sellable quantity is returned.']]);
                }

                if ($sellableQty > 0) {
                    $sellableLoc = StockLocation::query()->findOrFail($sellableLocationId);
                    $this->inventory->recordMovement([
                        'stock_location_id' => $vehicleLocation->id,
                        'variant_id' => $row->variant_id,
                        'quantity' => -1 * abs($sellableQty),
                        'unit_cost' => (string) $unitCost,
                        'movement_type' => 'trip_return_out',
                        'reference_type' => TripReturnVerification::class,
                        'reference_id' => $row->id,
                        'batch_no' => $row->batch_no,
                        'expiry_date' => $row->expiry_date?->toDateString(),
                        'occurred_at' => now(),
                        'created_by' => $request->user()->id,
                        'reason' => 'Trip return verified - sellable out of vehicle',
                    ]);
                    $this->inventory->recordMovement([
                        'stock_location_id' => $sellableLoc->id,
                        'variant_id' => $row->variant_id,
                        'quantity' => abs($sellableQty),
                        'unit_cost' => (string) $unitCost,
                        'movement_type' => 'trip_return_in',
                        'reference_type' => TripReturnVerification::class,
                        'reference_id' => $row->id,
                        'batch_no' => $row->batch_no,
                        'expiry_date' => $row->expiry_date?->toDateString(),
                        'occurred_at' => now(),
                        'created_by' => $request->user()->id,
                        'reason' => 'Trip return verified - sellable to warehouse',
                    ]);
                }

                if ($damagedQty > 0) {
                    $badLoc = StockLocation::query()->findOrFail($nonSellableLocationId);
                    $this->inventory->recordMovement([
                        'stock_location_id' => $vehicleLocation->id,
                        'variant_id' => $row->variant_id,
                        'quantity' => -1 * abs($damagedQty),
                        'unit_cost' => (string) $unitCost,
                        'movement_type' => 'trip_return_damaged_out',
                        'reference_type' => TripReturnVerification::class,
                        'reference_id' => $row->id,
                        'batch_no' => $row->batch_no,
                        'expiry_date' => $row->expiry_date?->toDateString(),
                        'occurred_at' => now(),
                        'created_by' => $request->user()->id,
                        'reason' => 'Trip return verified - damaged/expired out of vehicle',
                    ]);
                    $this->inventory->recordMovement([
                        'stock_location_id' => $badLoc->id,
                        'variant_id' => $row->variant_id,
                        'quantity' => abs($damagedQty),
                        'unit_cost' => (string) $unitCost,
                        'movement_type' => 'trip_return_damaged_in',
                        'reference_type' => TripReturnVerification::class,
                        'reference_id' => $row->id,
                        'batch_no' => $row->batch_no,
                        'expiry_date' => $row->expiry_date?->toDateString(),
                        'occurred_at' => now(),
                        'created_by' => $request->user()->id,
                        'reason' => 'Trip return verified - damaged/expired to non-sellable location',
                    ]);
                }

                $row->update([
                    'status' => 'verified',
                    'sellable_location_id' => $sellableLocationId,
                    'non_sellable_location_id' => $nonSellableLocationId,
                    'verified_by' => $request->user()->id,
                    'verified_at' => now(),
                ]);
            }

            $trip->update(['status' => $trip->status === 'active' ? 'returned' : $trip->status, 'returned_at' => $trip->returned_at ?? now()]);
            AuditLogger::log('trip.return_verification_verified', $trip, null, ['rows' => $rows->count()]);

            return $rows;
        });

        return response()->json(['data' => $result, 'summary' => $this->summary($trip->fresh())]);
    }

    public function summaryPayload(Trip $trip): JsonResponse
    {
        Gate::authorize('trips.create');
        return response()->json(['data' => $this->summary($trip)]);
    }

    private function loadedQty(Trip $trip, int $variantId, ?string $batchNo, ?string $expiryDate): float
    {
        $q = LoadingSheetItem::query()
            ->where('variant_id', $variantId)
            ->whereHas('loadingSheet', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'approved'));
        if ($batchNo) $q->where('batch_no', $batchNo);
        if ($expiryDate) $q->whereDate('expiry_date', $expiryDate);
        return round((float) $q->sum('quantity'), 3);
    }

    private function summary(Trip $trip): array
    {
        $loaded = (float) LoadingSheetItem::query()->whereHas('loadingSheet', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'approved'))->sum('quantity');
        $rows = TripReturnVerification::query()->where('trip_id', $trip->id)->get();
        $sold = (float) $rows->sum('sold_qty');
        $sellable = (float) $rows->sum('sellable_returned_qty');
        $damaged = (float) $rows->sum('damaged_returned_qty');
        $expired = (float) $rows->sum('expired_returned_qty');
        $missing = (float) $rows->sum('missing_qty');
        $accounted = $sold + $sellable + $damaged + $expired + $missing;

        $invoices = SalesInvoice::query()->where('trip_id', $trip->id)->where('status', 'confirmed');
        $totalSales = (float) (clone $invoices)->sum('total');
        $cashCollected = (float) (clone $invoices)->sum('paid_amount');
        $creditSales = (float) (clone $invoices)->sum('balance');
        $cogs = (float) SalesInvoiceItem::query()
            ->whereHas('invoice', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'confirmed'))
            ->sum(DB::raw('quantity * cost_snapshot'));
        $expensesTotal = (float) TripExpense::query()->where('trip_id', $trip->id)->sum('amount');
        $commissionPayable = (float) Commission::query()
            ->whereHas('invoice', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'confirmed'))
            ->whereIn('status', ['pending', 'earned', 'approved'])
            ->sum('commission_amount');

        $hasVerifiedRows = $rows->isNotEmpty() && $rows->where('status', '!=', 'verified')->isEmpty();
        $stockReconciled = $hasVerifiedRows && abs($loaded - $accounted) < 0.01;

        return [
            'loaded_qty' => round($loaded, 3),
            'sold_qty' => round($sold, 3),
            'sellable_returned_qty' => round($sellable, 3),
            'damaged_returned_qty' => round($damaged, 3),
            'expired_returned_qty' => round($expired, 3),
            'missing_qty' => round($missing, 3),
            'accounted_qty' => round($accounted, 3),
            'difference_qty' => round($loaded - $accounted, 3),
            'status' => $stockReconciled ? 'reconciled' : 'pending',
            'has_draft_rows' => $rows->where('status', 'draft')->count() > 0,
            'financial' => [
                'total_sales' => round($totalSales, 2),
                'cash_collected' => round($cashCollected, 2),
                'credit_sales' => round($creditSales, 2),
                'outstanding_receivables' => round($creditSales, 2),
                'expenses_total' => round($expensesTotal, 2),
                'cost_of_goods_sold' => round($cogs, 2),
                'gross_profit' => round($totalSales - $cogs, 2),
                'trip_contribution' => round(($totalSales - $cogs) - $expensesTotal, 2),
                'commission_payable' => round($commissionPayable, 2),
            ],
        ];
    }

    private function resolveVehicleLocation(Trip $trip): StockLocation
    {
        if ($trip->vehicle_id) {
            $location = StockLocation::query()->where('vehicle_id', $trip->vehicle_id)->where('type', 'vehicle')->first();
            if ($location) return $location;
        }
        $location = StockLocation::query()->where('type', 'vehicle')->where('name', 'Trip '.$trip->trip_no)->first();
        if ($location) return $location;
        throw ValidationException::withMessages(['trip' => ['Vehicle stock location not found for this trip. Approve loading first.']]);
    }
}
