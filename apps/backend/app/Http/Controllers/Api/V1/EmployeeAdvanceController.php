<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceDeduction;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EmployeeAdvanceController extends Controller
{
    public function __construct(private readonly AccountingPostingService $postings) {}
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('employees.manage');

        $query = EmployeeAdvance::query()
            ->with(['employee', 'paymentMethod', 'deductions.createdBy'])
            ->latest('advance_date')
            ->latest('id');

        if ($employeeId = $request->query('employee_id')) {
            $query->where('employee_id', $employeeId);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($from = $request->query('from')) {
            $query->whereDate('advance_date', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->whereDate('advance_date', '<=', $to);
        }

        return response()->json($query->paginate(min(100, max(1, (int) $request->query('per_page', 20)))));
    }

    public function show(EmployeeAdvance $employeeAdvance): JsonResponse
    {
        Gate::authorize('employees.manage');

        return response()->json([
            'data' => $employeeAdvance->load(['employee', 'paymentMethod', 'deductions.createdBy']),
        ]);
    }

    /**
     * Record an advance paid to an employee. The advance is tracked as an
     * employee receivable subledger balance (PRD §14.11 / §20.3).
     *
     * Accounting note: no journal entry is posted here. The PRD requires the
     * advance to appear as an employee receivable but the current chart of
     * accounts has no approved employee-advance receivable mapping. Auto-posting
     * is therefore intentionally left BLOCKED pending owner approval of the
     * mapping (do not invent an accounting rule).
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('employees.manage');

        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'advance_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'bank_account_id' => ['nullable', 'integer', 'exists:bank_accounts,id'],
            'reference' => ['nullable', 'string', 'max:191'],
            'notes' => ['nullable', 'string'],
        ]);

        if (! empty($data['cash_account_id']) && ! empty($data['bank_account_id'])) {
            throw ValidationException::withMessages([
                'cash_account_id' => ['Choose either a cash account or a bank account, not both.'],
            ]);
        }

        $amount = round((float) $data['amount'], 2);

        $advance = DB::transaction(function () use ($data, $amount, $request) {
            $advance = EmployeeAdvance::query()->create([
                'advance_no' => app(\App\Support\DocumentSequenceService::class)->next('employee_advance','ADV'),
                'employee_id' => $data['employee_id'],
                'advance_date' => $data['advance_date'],
                'amount' => $amount,
                'recovered_amount' => 0,
                'balance' => $amount,
                'status' => 'open',
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'cash_account_id' => $data['cash_account_id'] ?? null,
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            AuditLogger::log('employee_advance.created', $advance, null, $advance->toArray());
            $this->postings->postEmployeeAdvanceIssued($advance, $request->user()->id, optional($advance->advance_date)->toDateString());

            return $advance;
        });

        return response()->json(['data' => $advance->load(['employee', 'paymentMethod'])], 201);
    }

    /**
     * Record a recovery against an advance (salary/settlement deduction or a
     * cash repayment). Recovery remains traceable through the deduction ledger
     * and audit log (PRD §14.11).
     */
    public function recordRecovery(Request $request, EmployeeAdvance $employeeAdvance): JsonResponse
    {
        Gate::authorize('employees.manage');

        $data = $request->validate([
            'recovery_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'type' => ['required', 'string', 'in:deduction,repayment,adjustment'],
            'reference' => ['nullable', 'string', 'max:191'],
            'notes' => ['nullable', 'string'],
        ]);

        $advance = DB::transaction(function () use ($employeeAdvance, $data, $request) {
            $locked = EmployeeAdvance::query()->lockForUpdate()->findOrFail($employeeAdvance->id);

            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages(['status' => ['Cancelled advances cannot receive recoveries.']]);
            }
            if ($locked->status === 'settled' || (float) $locked->balance <= 0) {
                throw ValidationException::withMessages(['amount' => ['This advance is already fully settled.']]);
            }

            $amount = round((float) $data['amount'], 2);
            $balance = round((float) $locked->balance, 2);
            if ($amount > $balance) {
                throw ValidationException::withMessages([
                    'amount' => ["Recovery exceeds the outstanding balance of {$balance}."],
                ]);
            }

            $old = $locked->toArray();

            $deduction = EmployeeAdvanceDeduction::query()->create([
                'employee_advance_id' => $locked->id,
                'deduction_date' => $data['recovery_date'],
                'amount' => $amount,
                'type' => $data['type'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $recovered = round((float) $locked->recovered_amount + $amount, 2);
            $newBalance = round($balance - $amount, 2);

            $locked->update([
                'recovered_amount' => $recovered,
                'balance' => $newBalance,
                'status' => $newBalance <= 0 ? 'settled' : 'partially_settled',
                'updated_by' => $request->user()->id,
            ]);

            AuditLogger::log('employee_advance.recovery_recorded', $locked, $old, [
                'advance' => $locked->fresh()->toArray(),
                'recovery' => $deduction->toArray(),
            ]);
            $this->postings->postEmployeeAdvanceRecovered($locked->fresh(), $amount, $request->user()->id, $data['recovery_date'] ?? now()->toDateString(), (string)$deduction->id);

            return $locked->fresh();
        });

        return response()->json([
            'data' => $advance->load(['employee', 'deductions.createdBy']),
        ], 201);
    }

    public function cancel(Request $request, EmployeeAdvance $employeeAdvance): JsonResponse
    {
        Gate::authorize('employees.manage');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $advance = DB::transaction(function () use ($employeeAdvance, $data, $request) {
            $locked = EmployeeAdvance::query()->lockForUpdate()->findOrFail($employeeAdvance->id);

            if ($locked->status === 'cancelled') {
                return $locked;
            }
            if ((float) $locked->recovered_amount > 0 || $locked->deductions()->exists()) {
                throw ValidationException::withMessages([
                    'status' => ['An advance with recorded recoveries cannot be cancelled.'],
                ]);
            }

            $old = $locked->toArray();
            $locked->update([
                'status' => 'cancelled',
                'updated_by' => $request->user()->id,
            ]);

            AuditLogger::log('employee_advance.cancelled', $locked, $old, $locked->fresh()->toArray(), $data['reason']);

            return $locked->fresh();
        });

        return response()->json(['data' => $advance->load('employee')]);
    }

    /**
     * Outstanding employee advance (receivable) balances grouped by employee.
     */
    public function summary(): JsonResponse
    {
        Gate::authorize('employees.manage');

        $rows = EmployeeAdvance::query()
            ->selectRaw('employee_id, COUNT(*) as advance_count, SUM(amount) as advanced_total, SUM(recovered_amount) as recovered_total, SUM(balance) as outstanding_balance')
            ->whereIn('status', ['open', 'partially_settled'])
            ->groupBy('employee_id')
            ->with('employee:id,name,employee_no')
            ->get()
            ->map(fn ($row) => [
                'employee_id' => $row->employee_id,
                'employee' => $row->employee,
                'advance_count' => (int) $row->advance_count,
                'advanced_total' => round((float) $row->advanced_total, 2),
                'recovered_total' => round((float) $row->recovered_total, 2),
                'outstanding_balance' => round((float) $row->outstanding_balance, 2),
            ])
            ->values();

        return response()->json([
            'data' => $rows,
            'total_outstanding' => round((float) $rows->sum('outstanding_balance'), 2),
        ]);
    }
}
