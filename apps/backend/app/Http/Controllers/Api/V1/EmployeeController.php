<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('employees.manage');
        $search = trim((string) $request->query('search', ''));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $employees = Employee::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('employee_no', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
            ->orderBy('name')->paginate($perPage);

        return response()->json($employees);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('employees.manage');
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'employee_no' => ['nullable', 'string', 'max:64', 'unique:employees,employee_no'],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'joined_at' => ['nullable', 'date'],
            'salary_type' => ['sometimes', 'string', 'in:monthly,daily,commission'],
            'base_salary' => ['nullable', 'numeric', 'min:0'],
            'daily_rate' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $data['employee_no'] = $data['employee_no'] ?? (app(\App\Support\DocumentSequenceService::class)->next('employee','EMP'));
        $employee = Employee::query()->create($data);
        AuditLogger::log('employee.created', $employee, null, $employee->toArray());

        return response()->json(['data' => $employee], 201);
    }

    public function show(Employee $employee): JsonResponse
    {
        Gate::authorize('employees.manage');
        return response()->json(['data' => $employee]);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        Gate::authorize('employees.manage');
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'employee_no' => ['nullable', 'string', 'max:64', 'unique:employees,employee_no,'.$employee->id],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'role' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'joined_at' => ['nullable', 'date'],
            'salary_type' => ['sometimes', 'string', 'in:monthly,daily,commission'],
            'base_salary' => ['nullable', 'numeric', 'min:0'],
            'daily_rate' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $old = $employee->toArray();
        $employee->update($data);
        AuditLogger::log('employee.updated', $employee, $old, $employee->fresh()->toArray());
        return response()->json(['data' => $employee->fresh()]);
    }
}
