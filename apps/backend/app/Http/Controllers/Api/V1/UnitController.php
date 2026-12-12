<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UnitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('products.view');
        $search = trim((string) $request->query('search', ''));
        $q = Unit::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('symbol', 'like', "%{$search}%"))
            ->orderBy('name');

        return response()->json(['data' => $q->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('products.create');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', 'string', 'max:32'],
            'allow_decimal' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $unit = Unit::query()->create($data);
        AuditLogger::log('unit.created', $unit, null, $unit->toArray());

        return response()->json(['data' => $unit], 201);
    }

    public function update(Request $request, Unit $unit): JsonResponse
    {
        Gate::authorize('products.update');
        $old = $unit->toArray();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'symbol' => ['sometimes', 'string', 'max:32'],
            'allow_decimal' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $unit->update($data);
        AuditLogger::log('unit.updated', $unit, $old, $unit->fresh()->toArray());

        return response()->json(['data' => $unit]);
    }
}
