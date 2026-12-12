<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryBalance;
use App\Models\LoadingSheet;
use App\Models\LoadingSheetItem;
use App\Models\StockLocation;
use App\Models\Trip;
use App\Support\AuditLogger;
use App\Support\DocumentSequenceService;
use App\Support\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LoadingSheetController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly DocumentSequenceService $sequences) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('trips.create');
        $tripId = $request->query('trip_id');
        $sheets = LoadingSheet::query()
            ->with(['trip', 'warehouse', 'items.variant.product'])
            ->when($tripId, fn ($q) => $q->where('trip_id', $tripId))
            ->latest('id')
            ->paginate(20);

        return response()->json($sheets);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('trips.load');
        $data = $request->validate([
            'trip_id' => ['required', 'integer', 'exists:trips,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.batch_no' => ['nullable', 'string', 'max:64'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.expected_selling_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $sheet = DB::transaction(function () use ($data, $request) {
            $sheet = LoadingSheet::query()->create([
                'loading_no' => $this->sequences->next('loading_sheet', 'LOAD'),
                'trip_id' => $data['trip_id'],
                'warehouse_id' => $data['warehouse_id'],
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            foreach ($data['items'] as $item) {
                LoadingSheetItem::query()->create([
                    'loading_sheet_id' => $sheet->id,
                    'variant_id' => $item['variant_id'],
                    'batch_no' => $item['batch_no'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'] ?? 0,
                    'expected_selling_price' => $item['expected_selling_price'] ?? null,
                ]);
            }
            AuditLogger::log('loading_sheet.created', $sheet, null, $sheet->load('items')->toArray());

            return $sheet;
        });

        return response()->json(['data' => $sheet->load('items')], 201);
    }

    public function show(LoadingSheet $loadingSheet): JsonResponse
    {
        Gate::authorize('trips.create');
        $loadingSheet->load(['trip', 'warehouse', 'items.variant.product']);
        $summary = $this->summary($loadingSheet);
        return response()->json(['data' => $loadingSheet, 'summary' => $summary]);
    }

    private function summary(LoadingSheet $sheet): array
    {
        $totalQty = 0.0; $totalCost = 0.0; $potentialRevenue = 0.0;
        foreach ($sheet->items as $item) {
            $qty = (float) $item->quantity;
            $cost = (float) ($item->unit_cost ?? 0);
            $price = (float) ($item->expected_selling_price ?? 0);
            $totalQty += $qty;
            $totalCost += $qty * $cost;
            $potentialRevenue += $qty * $price;
        }
        $potentialGrossMargin = $potentialRevenue - $totalCost;
        return [
            'total_quantity' => round($totalQty, 3),
            'total_cost' => round($totalCost, 2),
            'potential_revenue' => round($potentialRevenue, 2),
            'potential_gross_margin' => round($potentialGrossMargin, 2),
        ];
    }

    public function approve(Request $request, LoadingSheet $loadingSheet): JsonResponse
    {
        Gate::authorize('trips.approve');

        if ($loadingSheet->status === 'approved') {
            return response()->json(['data' => $loadingSheet->load('items')]);
        }

        $data = $request->validate([
            'from_location_id' => ['required', 'integer', 'exists:stock_locations,id'],
        ]);

        $trip = Trip::query()->findOrFail($loadingSheet->trip_id);
        $from = StockLocation::query()->findOrFail($data['from_location_id']);
        if ((int) $from->warehouse_id !== (int) $loadingSheet->warehouse_id) {
            throw ValidationException::withMessages(['from_location_id' => ['Source location must belong to loading warehouse.']]);
        }

        $sheet = DB::transaction(function () use ($loadingSheet, $trip, $from, $request) {
            $loadingSheet->refresh();
            if ($loadingSheet->status === 'approved') {
                return $loadingSheet;
            }

            $vehicleLocation = $this->resolveVehicleLocation($trip);

            foreach ($loadingSheet->items as $item) {
                $qty = (float) $item->quantity;
                $cost = (float) ($item->unit_cost ?? 0);
                if ($cost <= 0) {
                    $balance = InventoryBalance::query()->where('stock_location_id', $from->id)->where('variant_id', $item->variant_id)->first();
                    $cost = (float) ($balance?->average_cost ?? 0);
                }
                $cost = round($cost, 4);

                $batchNo = $item->batch_no;
                $expiryDate = $item->expiry_date?->toDateString();

                $this->inventory->recordMovement([
                    'stock_location_id' => $from->id,
                    'variant_id' => $item->variant_id,
                    'quantity' => -1 * abs($qty),
                    'unit_cost' => (string) $cost,
                    'movement_type' => 'loading_out',
                    'reference_type' => LoadingSheet::class,
                    'reference_id' => $loadingSheet->id,
                    'batch_no' => $batchNo,
                    'expiry_date' => $expiryDate,
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                    'reason' => 'Loading sheet approved - warehouse out',
                ]);

                $this->inventory->recordMovement([
                    'stock_location_id' => $vehicleLocation->id,
                    'variant_id' => $item->variant_id,
                    'quantity' => abs($qty),
                    'unit_cost' => (string) $cost,
                    'movement_type' => 'loading_in',
                    'reference_type' => LoadingSheet::class,
                    'reference_id' => $loadingSheet->id,
                    'batch_no' => $batchNo,
                    'expiry_date' => $expiryDate,
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                    'reason' => 'Loading sheet approved - vehicle in',
                ]);
            }

            $old = $loadingSheet->toArray();
            $loadingSheet->update([
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
            $trip->update(['status' => 'active', 'started_at' => $trip->started_at ?? now()]);
            AuditLogger::log('loading_sheet.approved', $loadingSheet, $old, $loadingSheet->fresh()->toArray());

            return $loadingSheet;
        });

        return response()->json(['data' => $sheet->load('items')]);
    }

    private function resolveVehicleLocation(Trip $trip): StockLocation
    {
        if ($trip->vehicle_id) {
            $location = StockLocation::query()->where('vehicle_id', $trip->vehicle_id)->where('type', 'vehicle')->first();
            if ($location) {
                return $location;
            }

            return StockLocation::query()->create([
                'vehicle_id' => $trip->vehicle_id,
                'type' => 'vehicle',
                'name' => 'Vehicle #'.$trip->vehicle_id,
                'is_active' => true,
            ]);
        }

        $location = StockLocation::query()->where('type', 'vehicle')->where('name', 'Trip '.$trip->trip_no)->first();
        if ($location) {
            return $location;
        }

        return StockLocation::query()->create([
            'type' => 'vehicle',
            'name' => 'Trip '.$trip->trip_no,
            'is_active' => true,
        ]);
    }
}
