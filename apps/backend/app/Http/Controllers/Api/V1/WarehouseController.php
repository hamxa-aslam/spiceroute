<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StockLocation;
use App\Models\Warehouse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WarehouseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('warehouses.view');
        $search = trim((string) $request->query('search', ''));
        $q = Warehouse::query()->with('stockLocations')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
            ->orderBy('name');

        return response()->json(['data' => $q->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('warehouses.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:32', 'unique:warehouses,code'],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $warehouse = Warehouse::query()->create($data);

        // Create a default warehouse stock location for receiving/stock ops.
        StockLocation::query()->create([
            'warehouse_id' => $warehouse->id,
            'type' => 'warehouse',
            'name' => $warehouse->name.' - Main',
            'is_active' => true,
        ]);

        AuditLogger::log('warehouse.created', $warehouse, null, $warehouse->toArray());

        return response()->json(['data' => $warehouse->load('stockLocations')], 201);
    }

    public function update(Request $request, Warehouse $warehouse): JsonResponse
    {
        Gate::authorize('warehouses.manage');
        $old = $warehouse->toArray();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['sometimes', 'string', 'max:32', 'unique:warehouses,code,'.$warehouse->id],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $warehouse->update($data);
        AuditLogger::log('warehouse.updated', $warehouse, $old, $warehouse->fresh()->toArray());

        return response()->json(['data' => $warehouse->load('stockLocations')]);
    }
}
