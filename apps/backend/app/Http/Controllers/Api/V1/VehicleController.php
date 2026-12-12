<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VehicleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('distribution.manage');
        $search = trim((string) $request->query('search', ''));
        $q = Vehicle::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('registration_no', 'like', "%{$search}%"))
            ->orderBy('name');

        return response()->json(['data' => $q->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('distribution.manage');
        $data = $request->validate([
            'registration_no' => ['required', 'string', 'max:64', 'unique:vehicles,registration_no'],
            'name' => ['required', 'string', 'max:255'],
            'capacity' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $vehicle = Vehicle::query()->create($data);
        AuditLogger::log('vehicle.created', $vehicle, null, $vehicle->toArray());

        return response()->json(['data' => $vehicle], 201);
    }

    public function show(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('distribution.manage');
        return response()->json(['data' => $vehicle]);
    }

    public function update(Request $request, Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('distribution.manage');
        $data = $request->validate([
            'registration_no' => ['sometimes', 'required', 'string', 'max:64', 'unique:vehicles,registration_no,'.$vehicle->id],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:100'],
            'capacity' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $old = $vehicle->toArray();
        $vehicle->update($data);
        AuditLogger::log('vehicle.updated', $vehicle, $old, $vehicle->fresh()->toArray());
        return response()->json(['data' => $vehicle->fresh()]);
    }
}
