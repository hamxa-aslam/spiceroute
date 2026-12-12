<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TripExpense;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TripExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('trips.create');
        $q = TripExpense::query()->with('trip');
        if ($request->filled('trip_id')) $q->where('trip_id', $request->integer('trip_id'));
        return response()->json(['data' => $q->latest('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('trips.create');
        $data = $request->validate([
            'trip_id' => ['required', 'integer', 'exists:trips,id'],
            'category' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
        ]);
        $data['status'] = 'recorded';
        $data['recorded_by'] = $request->user()->id;
        $expense = TripExpense::query()->create($data);
        AuditLogger::log('trip_expense.created', $expense, null, $expense->toArray());
        return response()->json(['data' => $expense->load('trip')], 201);
    }

    public function verify(Request $request, TripExpense $tripExpense): JsonResponse
    {
        Gate::authorize('trips.settle');
        if ($tripExpense->status === 'verified') {
            throw ValidationException::withMessages(['status' => ['Trip expense is already verified.']]);
        }
        $old = $tripExpense->toArray();
        $tripExpense->update(['status' => 'verified', 'verified_by' => $request->user()->id]);
        AuditLogger::log('trip_expense.verified', $tripExpense, $old, $tripExpense->fresh()->toArray());
        return response()->json(['data' => $tripExpense->fresh()->load('trip')]);
    }
}