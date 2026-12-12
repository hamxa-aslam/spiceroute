<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CommissionController extends Controller
{
    public function __construct(private readonly AccountingPostingService $postings) {}
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('commissions.view');
        $q = Commission::query()->with(['employee', 'invoice.customer', 'rule'])->latest('id');
        if ($request->filled('employee_id')) $q->where('employee_id', $request->integer('employee_id'));
        if ($request->filled('status')) $q->where('status', $request->string('status'));
        return response()->json($q->paginate(50));
    }

    public function summary(Request $request): JsonResponse
    {
        Gate::authorize('commissions.view');
        $rows = Commission::query()
            ->selectRaw('employee_id, status, COUNT(*) as count, COALESCE(SUM(commission_amount),0) as total_amount')
            ->groupBy('employee_id', 'status')
            ->with('employee')
            ->get();
        return response()->json(['data' => $rows]);
    }

    public function rules(): JsonResponse
    {
        Gate::authorize('commissions.view');
        return response()->json(['data' => CommissionRule::query()->orderByDesc('id')->get()]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        Gate::authorize('commissions.manage');
        $data = $request->validate([
            'scope' => ['required', 'string', 'in:global,salesman,category,product,variant'],
            'reference_id' => ['nullable', 'integer'],
            'rate_type' => ['required', 'string', 'in:percent,fixed'],
            'rate' => ['required', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'effective_from' => ['required', 'date'],
        ]);
        $rule = CommissionRule::query()->create($data);
        return response()->json(['data' => $rule], 201);
    }

    public function approve(Request $request, Commission $commission): JsonResponse
    {
        Gate::authorize('commissions.manage');
        if ($commission->status === 'paid') return response()->json(['data' => $commission]);
        if (!in_array($commission->status, ['pending','earned','approved'], true)) {
            throw ValidationException::withMessages(['status' => ['Only pending/earned commissions can be approved.']]);
        }
        $old = $commission->toArray();
        DB::transaction(function () use ($commission, $request, $old) {
            $commission->update(['status' => 'approved', 'approved_by' => $request->user()->id]);
            $this->postings->postCommissionApproved($commission, $request->user()->id, now()->toDateString());
            AuditLogger::log('commission.approved', $commission, $old, $commission->fresh()->toArray());
        });
        return response()->json(['data' => $commission->fresh(['employee','invoice','rule'])]);
    }

    public function pay(Request $request, Commission $commission): JsonResponse
    {
        Gate::authorize('commissions.manage');
        $data = $request->validate([
            'payment_method' => ['nullable','string','max:50'],
            'paid_at' => ['nullable','date'],
        ]);
        if ($commission->status === 'paid') return response()->json(['data' => $commission]);
        if ($commission->status !== 'approved') {
            // Allow direct pay from earned if already approved logically? keep strict: require approved.
            if ($commission->status === 'earned' || $commission->status === 'pending') {
                // auto-approve then pay for workflow simplicity
                $this->approve($request, $commission);
                $commission->refresh();
            } else {
                throw ValidationException::withMessages(['status' => ['Commission must be approved before payout.']]);
            }
        }
        $old = $commission->toArray();
        DB::transaction(function () use ($commission, $request, $old, $data) {
            // ensure approval posting exists
            $this->postings->postCommissionApproved($commission, $request->user()->id, now()->toDateString());
            $commission->update(['status' => 'paid', 'paid_at' => $data['paid_at'] ?? now(), 'approved_by' => $commission->approved_by ?: $request->user()->id]);
            $this->postings->postCommissionPaid($commission, $request->user()->id, $data['payment_method'] ?? 'cash', isset($data['paid_at']) ? (string)$data['paid_at'] : now()->toDateString());
            AuditLogger::log('commission.paid', $commission, $old, $commission->fresh()->toArray());
        });
        return response()->json(['data' => $commission->fresh(['employee','invoice','rule'])]);
    }
}
