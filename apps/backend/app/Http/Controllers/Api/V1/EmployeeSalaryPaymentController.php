<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceDeduction;
use App\Models\EmployeeSalaryPayment;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EmployeeSalaryPaymentController extends Controller
{
    public function __construct(private readonly AccountingPostingService $postings) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('employees.manage');

        $query = EmployeeSalaryPayment::query()->with('employee')->latest('paid_at')->latest('id');
        if ($request->filled('employee_id')) $query->where('employee_id', $request->integer('employee_id'));
        if ($request->filled('type')) $query->where('type', $request->string('type'));
        if ($from = $request->query('from')) $query->whereDate('paid_at', '>=', $from);
        if ($to = $request->query('to')) $query->whereDate('paid_at', '<=', $to);

        return response()->json($query->paginate(100));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('employees.manage');

        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'type' => ['required', 'string', 'in:monthly,daily'],
            'period_month' => ['nullable', 'date'],
            'work_date' => ['nullable', 'date'],
            'days_worked' => ['nullable', 'numeric', 'min:0'],
            'rate' => ['required', 'numeric', 'min:0'],
            'gross_amount' => ['nullable', 'numeric', 'min:0'],
            'advance_deduction' => ['nullable', 'numeric', 'min:0'],
            'advance_id' => ['nullable', 'integer', 'exists:employee_advances,id'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'paid_at' => ['required', 'date'],
        ]);

        if ($data['type'] === 'monthly' && empty($data['period_month'])) {
            throw ValidationException::withMessages(['period_month' => ['Period month is required for monthly salary.']]);
        }
        if ($data['type'] === 'daily' && empty($data['work_date'])) {
            throw ValidationException::withMessages(['work_date' => ['Work date is required for daily wage.']]);
        }

        $gross = isset($data['gross_amount']) ? round((float) $data['gross_amount'], 2) : round((float) $data['rate'] * (float) ($data['days_worked'] ?? 1), 2);
        if ($gross <= 0) {
            throw ValidationException::withMessages(['gross_amount' => ['Gross amount must be greater than zero.']]);
        }
        $deduction = round((float) ($data['advance_deduction'] ?? 0), 2);
        if ($deduction < 0) $deduction = 0;
        if ($deduction > $gross) {
            throw ValidationException::withMessages(['advance_deduction' => ['Advance deduction cannot exceed gross amount.']]);
        }
        $net = round($gross - $deduction, 2);

        $payment = DB::transaction(function () use ($data, $request, $gross, $deduction, $net) {
            $payment = EmployeeSalaryPayment::query()->create([
                'employee_id' => $data['employee_id'],
                'type' => $data['type'],
                'period_month' => $data['period_month'] ?? null,
                'work_date' => $data['work_date'] ?? null,
                'days_worked' => $data['days_worked'] ?? null,
                'rate' => $data['rate'],
                'gross_amount' => $gross,
                'advance_deduction' => $deduction,
                'net_amount' => $net,
                'payment_method' => $data['payment_method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'paid_at' => $data['paid_at'],
                'created_by' => $request->user()->id,
            ]);

            // Manual link/deduct employee advance (BD-013). If an advance is selected, record a recovery.
            if ($deduction > 0 && !empty($data['advance_id'])) {
                $advance = EmployeeAdvance::query()->whereKey($data['advance_id'])->lockForUpdate()->firstOrFail();
                if ((int) $advance->employee_id !== (int) $data['employee_id']) {
                    throw ValidationException::withMessages(['advance_id' => ['Selected advance belongs to a different employee.']]);
                }
                if ($deduction > (float) $advance->balance) {
                    throw ValidationException::withMessages(['advance_deduction' => ['Advance deduction exceeds selected advance balance.']]);
                }
                $old = $advance->toArray();
                $recovered = round((float) $advance->recovered_amount + $deduction, 2);
                $balance = round((float) $advance->amount - $recovered, 2);
                $advance->update([
                    'recovered_amount' => $recovered,
                    'balance' => $balance,
                    'status' => $balance <= 0 ? 'recovered' : 'open',
                    'updated_by' => $request->user()->id,
                ]);
                $deductionRow = EmployeeAdvanceDeduction::query()->create([
                    'employee_advance_id' => $advance->id,
                    'amount' => $deduction,
                    'recovery_date' => $data['paid_at'],
                    'notes' => 'Deducted from salary/wage payment #'.$payment->id.($data['notes'] ? (': '.$data['notes']) : ''),
                    'created_by' => $request->user()->id,
                ]);
                AuditLogger::log('employee_advance.recovery_recorded', $advance, $old, [
                    'advance' => $advance->fresh()->toArray(),
                    'recovery' => $deductionRow->toArray(),
                    'salary_payment_id' => $payment->id,
                ]);
                $this->postings->postEmployeeAdvanceRecovered($advance->fresh(), $deduction, $request->user()->id, $data['paid_at'], 'salary-'.$payment->id);
            } elseif ($deduction > 0 && empty($data['advance_id'])) {
                // Deduction stated but no advance selected - keep as manual note-only deduction? safer to require link.
                throw ValidationException::withMessages(['advance_id' => ['Select an employee advance to deduct, or set deduction to 0.']]);
            }

            // Post net salary/wage payout (DR Salaries & Wages Expense / CR Cash/Bank) - net of advance deductions.
            if ($net > 0) {
                $this->postings->postSalaryWagePaid($payment, $request->user()->id, $data['paid_at']);
            }

            AuditLogger::log('employee_salary_payment.created', $payment, null, $payment->toArray());
            return $payment;
        });

        return response()->json(['data' => $payment->load('employee')], 201);
    }
}
