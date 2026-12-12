<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StockLocation;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockLocationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('inventory.view');
        $search = trim((string) $request->query('search', ''));
        $warehouseId = $request->query('warehouse_id');
        $locations = StockLocation::query()->with('warehouse')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('type', 'like', "%{$search}%"))
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->orderBy('name')->get();

        return response()->json(['data' => $locations]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('warehouses.manage');
        $data = $request->validate([
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'vehicle_id' => ['nullable', 'integer'],
            'type' => ['required', 'string', 'in:warehouse,vehicle,damaged'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $this->validateOwner($data);

        $location = StockLocation::query()->create($data);
        AuditLogger::log('stock_location.created', $location, null, $location->toArray());

        return response()->json(['data' => $location->load('warehouse')], 201);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateOwner(array $data): void
    {
        $warehouseId = $data['warehouse_id'] ?? null;
        $vehicleId = $data['vehicle_id'] ?? null;
        $type = $data['type'];

        $valid = match ($type) {
            'warehouse', 'damaged' => ! empty($warehouseId) && empty($vehicleId),
            'vehicle' => ! empty($vehicleId) && empty($warehouseId),
            default => false,
        };

        if (! $valid) {
            abort(response()->json([
                'message' => 'Invalid stock location owner for type.',
                'errors' => ['type' => ['Stock location owner does not match type.']],
            ], 422));
        }
    }
}
