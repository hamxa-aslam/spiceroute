<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripSalesman;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TripController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('trips.create');

        return response()->json(Trip::query()->with(['warehouse', 'vehicle', 'salesmen.employee'])->latest('id')->paginate(20));
    }

    public function show(Trip $trip): JsonResponse
    {
        Gate::authorize('trips.create');

        return response()->json(['data' => $trip->load(['warehouse', 'vehicle', 'salesmen.employee', 'loadingSheets.items.variant.product', 'settlement', 'returnVerifications.variant.product'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('trips.create');
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'trip_date' => ['required', 'date'],
            'destinations' => ['nullable', 'string'],
            'salesmen' => ['required', 'array', 'min:1'],
            'salesmen.*.employee_id' => ['required', 'integer', 'exists:employees,id', 'distinct'],
            'salesmen.*.role' => ['nullable', 'string', 'max:100'],
        ]);

        $trip = DB::transaction(function () use ($data, $request) {
            $trip = Trip::query()->create([
                'trip_no' => app(\App\Support\DocumentSequenceService::class)->next('trip','TRIP'),
                'warehouse_id' => $data['warehouse_id'],
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'trip_date' => $data['trip_date'],
                'destinations' => $data['destinations'] ?? null,
                'status' => 'planned',
                'created_by' => $request->user()->id,
            ]);

            foreach ($data['salesmen'] as $s) {
                TripSalesman::query()->create([
                    'trip_id' => $trip->id,
                    'employee_id' => $s['employee_id'],
                    'role' => $s['role'] ?? null,
                ]);
            }

            AuditLogger::log('trip.created', $trip, null, $trip->load('salesmen')->toArray());

            return $trip;
        });

        return response()->json(['data' => $trip->load(['warehouse', 'vehicle', 'salesmen.employee'])], 201);
    }

    public function update(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('trips.create');
        if (in_array($trip->status, ['settled'], true)) {
            return response()->json(['message' => 'Settled trip cannot be edited.'], 422);
        }
        $data = $request->validate([
            'warehouse_id' => ['sometimes', 'integer', 'exists:warehouses,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'trip_date' => ['sometimes', 'date'],
            'destinations' => ['nullable', 'string'],
            'distance_km' => ['nullable', 'numeric', 'min:0'],
            'fuel_liters' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', 'string', 'in:planned,active,returned,cancelled'],
        ]);

        $old = $trip->toArray();
        $status = $data['status'] ?? $trip->status;
        // Guard status transitions: do not allow reverting settled; allow planned->active/cancelled, active->returned/cancelled, returned->active/cancelled (admin correction) only when not settled.
        if ($status === 'active' && !$trip->started_at) $data['started_at'] = now();
        if ($status === 'returned' && !$trip->returned_at) $data['returned_at'] = now();
        $trip->update($data);
        AuditLogger::log('trip.updated', $trip, $old, $trip->fresh()->toArray());
        return response()->json(['data' => $trip->fresh()->load(['warehouse', 'vehicle', 'salesmen.employee'])]);
    }
}
