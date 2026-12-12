<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Commission;
use App\Models\LoadingSheetItem;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\TripReturnVerification;
use App\Models\TripSettlement;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TripSettlementController extends Controller
{
    public function __construct(private readonly AccountingPostingService $postings) {}
    public function reconciliation(Trip $trip): JsonResponse
    {
        Gate::authorize('trips.create');

        return response()->json(['data' => $this->buildReconciliation($trip)]);
    }

    public function settle(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('trips.settle');

        if ($trip->status === 'settled') {
            throw ValidationException::withMessages(['trip' => ['Trip is already settled.']]);
        }

        // Manual inputs are accepted for backward compatibility but authoritative
        // financial/stock totals are computed from actual source transactions.
        $request->validate([
            'cash_collected' => ['nullable', 'numeric', 'min:0'],
            'credit_sales' => ['nullable', 'numeric', 'min:0'],
            'sellable_returned' => ['nullable', 'numeric', 'min:0'],
            'damaged_returned' => ['nullable', 'numeric', 'min:0'],
            'expired_returned' => ['nullable', 'numeric', 'min:0'],
            'expenses_total' => ['nullable', 'numeric', 'min:0'],
            'variance' => ['nullable', 'numeric'],
        ]);

        $reconciliation = $this->buildReconciliation($trip);

        $settlement = DB::transaction(function () use ($trip, $request, $reconciliation) {
            $settlement = TripSettlement::query()->updateOrCreate(
                ['trip_id' => $trip->id],
                [
                    'status' => 'draft',
                    'cash_collected' => $reconciliation['financial']['cash_collected'],
                    'credit_sales' => $reconciliation['financial']['credit_sales'],
                    'sellable_returned' => $reconciliation['stock']['sellable_returned_qty'],
                    'damaged_returned' => $reconciliation['stock']['damaged_returned_qty'],
                    'expired_returned' => $reconciliation['stock']['expired_returned_qty'],
                    'expenses_total' => $reconciliation['financial']['expenses_total'],
                    'variance' => $reconciliation['stock']['difference_qty'],
                    'settled_by' => $request->user()->id,
                ]
            );

            $trip->update(['status' => 'returned', 'returned_at' => $trip->returned_at ?? now()]);
            AuditLogger::log('trip.settlement_saved', $settlement, null, [
                'settlement' => $settlement->toArray(),
                'reconciliation' => $reconciliation['summary'],
            ]);

            return $settlement;
        });

        return response()->json(['data' => $settlement, 'reconciliation' => $reconciliation]);
    }

    public function approve(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('trips.settle');

        $data = $request->validate([
            'override_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $settlement = TripSettlement::query()->where('trip_id', $trip->id)->first();
        if (! $settlement) {
            throw ValidationException::withMessages(['settlement' => ['Settlement must be recorded before approval.']]);
        }
        if ($settlement->status === 'approved') {
            return response()->json(['data' => $settlement]);
        }

        $reconciliation = $this->buildReconciliation($trip);
        $issues = $reconciliation['summary']['issues'] ?? [];
        $overrideReason = trim((string) ($data['override_reason'] ?? ''));
        $isOverride = false;
        if (! empty($issues)) {
            // BD-014: allow authorized override only with mandatory reason + audit + explicit variance posting.
            if ($overrideReason === '') {
                throw ValidationException::withMessages([
                    'settlement' => $issues,
                    'override_reason' => ['Override reason is required to approve an unresolved trip discrepancy.'],
                ]);
            }
            $isOverride = true;
        }

        $settlement = DB::transaction(function () use ($trip, $settlement, $request, $reconciliation, $isOverride, $overrideReason) {
            $old = $settlement->toArray();
            $settlement->update([
                'status' => 'approved',
                'cash_collected' => $reconciliation['financial']['cash_collected'],
                'credit_sales' => $reconciliation['financial']['credit_sales'],
                'sellable_returned' => $reconciliation['stock']['sellable_returned_qty'],
                'damaged_returned' => $reconciliation['stock']['damaged_returned_qty'],
                'expired_returned' => $reconciliation['stock']['expired_returned_qty'],
                'expenses_total' => $reconciliation['financial']['expenses_total'],
                'variance' => $reconciliation['stock']['difference_qty'],
                'approved_by' => $request->user()->id,
                'settled_at' => now(),
            ]);
            $trip->update(['status' => 'settled', 'settled_at' => now()]);

            if ($isOverride) {
                // Explicit posting to Trip Shortage/Variance account (BD-014 approved mapping).
                $missingQty = (float) ($reconciliation['stock']['missing_qty'] ?? 0);
                $avgCost = $this->averageLoadedUnitCost($trip);
                $shortageValue = round($missingQty * $avgCost, 2);
                $this->postings->postTripShortageVariance($trip, $shortageValue, $request->user()->id, $overrideReason, now()->toDateString());
                AuditLogger::log('trip.settlement_override_approved', $settlement, $old, [
                    'settlement' => $settlement->fresh()->toArray(),
                    'reconciliation' => $reconciliation['summary'],
                    'override_reason' => $overrideReason,
                    'shortage_value' => $shortageValue,
                ]);
            } else {
                AuditLogger::log('trip.settlement_approved', $settlement, $old, [
                    'settlement' => $settlement->fresh()->toArray(),
                    'reconciliation' => $reconciliation['summary'],
                ]);
            }

            return $settlement;
        });

        return response()->json(['data' => $settlement, 'reconciliation' => $reconciliation, 'override' => $isOverride]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildReconciliation(Trip $trip): array
    {
        $trip->loadMissing(['warehouse:id,name', 'vehicle:id,name', 'salesmen.employee:id,name,employee_no', 'settlement']);

        $loaded = (float) LoadingSheetItem::query()
            ->whereHas('loadingSheet', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'approved'))
            ->sum('quantity');

        $verificationRows = TripReturnVerification::query()->where('trip_id', $trip->id)->get();
        $soldQty = (float) $verificationRows->sum('sold_qty');
        $sellableReturned = (float) $verificationRows->sum('sellable_returned_qty');
        $damagedReturned = (float) $verificationRows->sum('damaged_returned_qty');
        $expiredReturned = (float) $verificationRows->sum('expired_returned_qty');
        $missingQty = (float) $verificationRows->sum('missing_qty');
        $accounted = $soldQty + $sellableReturned + $damagedReturned + $expiredReturned + $missingQty;
        $difference = round($loaded - $accounted, 3);

        $invoices = SalesInvoice::query()->where('trip_id', $trip->id)->where('status', 'confirmed');
        $totalSales = (float) (clone $invoices)->sum('total');
        $cashCollected = (float) (clone $invoices)->sum('paid_amount');
        $creditSales = (float) (clone $invoices)->sum('balance');

        $cogs = (float) SalesInvoiceItem::query()
            ->whereHas('invoice', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'confirmed'))
            ->sum(DB::raw('quantity * cost_snapshot'));

        $expensesTotal = (float) TripExpense::query()->where('trip_id', $trip->id)->sum('amount');
        $commissionPayable = (float) Commission::query()
            ->whereHas('invoice', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'confirmed'))
            ->whereIn('status', ['pending', 'earned', 'approved'])
            ->sum('commission_amount');

        $grossProfit = round($totalSales - $cogs, 2);
        $tripContribution = round($grossProfit - $expensesTotal, 2);

        $hasVerifiedRows = $verificationRows->isNotEmpty() && $verificationRows->where('status', '!=', 'verified')->isEmpty();
        $stockReconciled = $hasVerifiedRows && abs($difference) < 0.01;

        $issues = [];
        if ($verificationRows->isEmpty()) {
            $issues[] = 'No return verification rows recorded.';
        }
        if ($verificationRows->where('status', 'draft')->isNotEmpty()) {
            $issues[] = 'Draft return verification rows must be verified before approval.';
        }
        if (abs($difference) >= 0.01) {
            $issues[] = 'Stock difference exists (loaded does not equal sold + returned + damaged + expired + missing).';
        }

        return [
            'trip' => [
                'id' => $trip->id,
                'trip_no' => $trip->trip_no,
                'status' => $trip->status,
                'trip_date' => $trip->trip_date?->toDateString(),
                'warehouse' => $trip->warehouse?->name,
                'vehicle' => $trip->vehicle?->name,
                'salesmen' => $trip->salesmen->map(fn ($s) => [
                    'id' => $s->employee_id,
                    'name' => $s->employee?->name,
                    'employee_no' => $s->employee?->employee_no,
                    'role' => $s->role,
                ])->values(),
            ],
            'stock' => [
                'loaded_qty' => round($loaded, 3),
                'sold_qty' => round($soldQty, 3),
                'sellable_returned_qty' => round($sellableReturned, 3),
                'damaged_returned_qty' => round($damagedReturned, 3),
                'expired_returned_qty' => round($expiredReturned, 3),
                'missing_qty' => round($missingQty, 3),
                'accounted_qty' => round($accounted, 3),
                'difference_qty' => $difference,
                'is_reconciled' => $stockReconciled,
            ],
            'financial' => [
                'total_sales' => round($totalSales, 2),
                'cash_collected' => round($cashCollected, 2),
                'credit_sales' => round($creditSales, 2),
                'outstanding_receivables' => round($creditSales, 2),
                'expenses_total' => round($expensesTotal, 2),
                'cost_of_goods_sold' => round($cogs, 2),
                'gross_profit' => $grossProfit,
                'trip_contribution' => $tripContribution,
                'commission_payable' => round($commissionPayable, 2),
            ],
            'settlement' => $trip->settlement,
            'summary' => [
                'stock_reconciled' => $stockReconciled,
                'can_approve' => empty($issues),
                'issues' => $issues,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $reconciliation
     */
    private function assertReconcilable(array $reconciliation): void
    {
        $issues = $reconciliation['summary']['issues'] ?? [];
        if (! empty($issues)) {
            throw ValidationException::withMessages([
                'settlement' => $issues,
            ]);
        }
    }

    private function averageLoadedUnitCost(Trip $trip): float
    {
        $items = LoadingSheetItem::query()
            ->whereHas('loadingSheet', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'approved'))
            ->get(['quantity', 'unit_cost']);
        $qty = (float) $items->sum('quantity');
        if ($qty <= 0) return 0.0;
        $value = 0.0;
        foreach ($items as $it) { $value += ((float) $it->quantity) * ((float) $it->unit_cost); }
        return $value / $qty;
    }
}
