<?php

namespace App\Support;

use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Employee;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;

/**
 * BD-004 (APPROVED Option C): commission proportional to collected payments.
 * - Earned when payment is confirmed/allocated (cash sale = collected immediately).
 * - Partial payments earn proportionally.
 * - Payment reversal / sales return / cancellation reverses commission (recalculates down; zero => reversed).
 *
 * Basis (narrow sub-decision, PRD does not specify): commission is calculated on collected amount
 * proportional to invoice NET TOTAL after discount (SalesInvoice.total). This is conservative/auditable
 * from existing schema; no gross-margin invention.
 */
class CommissionService
{
    public function syncForPayment(Payment $payment): void
    {
        if ($payment->status !== 'confirmed') {
            return;
        }

        $allocations = PaymentAllocation::query()->where('payment_id', $payment->id)->get();
        foreach ($allocations as $alloc) {
            $this->syncForInvoice((int) $alloc->invoice_id);
        }

        if ($payment->invoice_id && ! $allocations->contains('invoice_id', $payment->invoice_id)) {
            $this->syncForInvoice((int) $payment->invoice_id);
        }
    }

    public function syncForInvoice(int $invoiceId): void
    {
        $invoice = SalesInvoice::query()->find($invoiceId);
        if (! $invoice || ! $invoice->salesman_id) {
            return;
        }
        $employee = Employee::query()->find($invoice->salesman_id);
        if (! $employee) {
            $employee = Employee::query()->where('user_id', $invoice->salesman_id)->first();
        }
        if (! $employee) {
            return;
        }

        $rule = $this->resolveRule($invoice);
        if (! $rule) {
            return;
        }

        $collected = (float) PaymentAllocation::query()
            ->where('invoice_id', $invoice->id)
            ->whereHas('payment', fn ($q) => $q->where('status', 'confirmed'))
            ->sum('amount');
        $collected = round(min($collected, (float) $invoice->total), 2);

        $returned = (float) SalesReturn::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', 'confirmed')
            ->sum('total');
        $netSale = round(max(0, (float) $invoice->total - $returned), 2);

        $invoiceBlocked = in_array($invoice->status, ['cancelled', 'void'], true);
        $earnedBase = $invoiceBlocked ? 0.0 : min($collected, $netSale);
        $earnedBase = round($earnedBase, 2);

        $amount = $this->calculateAmount($rule, $earnedBase, $netSale);
        $amount = round($amount, 2);

        $existing = Commission::query()
            ->where('employee_id', $employee->id)
            ->where('sales_invoice_id', $invoice->id)
            ->where('commission_rule_id', $rule->id)
            ->first();

        if ($amount <= 0.0) {
            if ($existing && $existing->status !== 'reversed') {
                $oldStatus = $existing->status;
                $existing->update([
                    'base_amount' => $earnedBase,
                    'commission_amount' => 0,
                    'status' => 'reversed',
                ]);
                $this->reverseCommissionGlIfNeeded($existing->fresh(), $oldStatus);
            } elseif (! $existing) {
                // No commission was ever earned; nothing to persist.
            }
            return;
        }

        // If commission was previously approved/paid but amount changed down, reverse old GL before re-earning.
        $wasPosted = $existing && in_array($existing->status, ['approved', 'paid'], true);
        $amountChanged = $existing && round((float) $existing->commission_amount, 2) !== $amount;
        if ($wasPosted && $amountChanged) {
            $oldStatus = $existing->status;
            $this->reverseCommissionGlIfNeeded($existing, $oldStatus);
        }

        Commission::query()->updateOrCreate(
            [
                'employee_id' => $employee->id,
                'sales_invoice_id' => $invoice->id,
                'commission_rule_id' => $rule->id,
            ],
            [
                'base_amount' => $earnedBase,
                'commission_amount' => $amount,
                'status' => 'earned',
                'earned_at' => $existing?->earned_at ?? now(),
                'approved_by' => null,
                'paid_at' => null,
            ]
        );
    }

    public function reverseForPayment(Payment $payment): void
    {
        $invoiceIds = PaymentAllocation::query()->where('payment_id', $payment->id)->pluck('invoice_id')->all();
        if ($payment->invoice_id) {
            $invoiceIds[] = (int) $payment->invoice_id;
        }
        foreach (array_unique(array_filter($invoiceIds)) as $invoiceId) {
            $this->syncForInvoice((int) $invoiceId);
        }
    }

    private function resolveRule(SalesInvoice $invoice): ?CommissionRule
    {
        $now = now();

        $base = CommissionRule::query()->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('effective_from')->orWhere('effective_from', '<=', $now);
            });

        $rule = (clone $base)->where('scope', 'salesman')->where('reference_id', $invoice->salesman_id)->orderByDesc('effective_from')->first();
        if (! $rule) {
            $rule = (clone $base)->where('scope', 'global')->whereNull('reference_id')->orderByDesc('effective_from')->first();
        }
        return $rule;
    }

    private function reverseCommissionGlIfNeeded(Commission $commission, string $oldStatus): void
    {
        if (! in_array($oldStatus, ['approved', 'paid'], true)) {
            return;
        }
        try {
            $postings = app(AccountingPostingService::class);
            $userId = (int) (auth()->id() ?? $commission->approved_by ?? 1);
            // Reverse payout first if it was paid (clawback/reversal accounting entry), then reverse approval.
            if ($oldStatus === 'paid') {
                $postings->reverseCommissionPaid($commission, $userId, now()->toDateString());
            }
            $postings->reverseCommissionApproval($commission, $userId, now()->toDateString());
        } catch (\Throwable $e) {
            // Do not block commission status reconciliation; GL reversal absence is surfaced via missing journal.
            report($e);
        }
    }

    private function calculateAmount(CommissionRule $rule, float $collectedBase, float $netSale): float
    {
        // Proportional on collected amount (Option C). Basis = invoice net total after discount, minus confirmed returns.
        $rate = (float) $rule->rate;
        if ($rule->rate_type === 'percent') {
            return round($collectedBase * ($rate / 100), 2);
        }
        // fixed: fixed amount for fully collected net sale, prorated.
        if ($netSale > 0) {
            $ratio = min(1.0, $collectedBase / $netSale);
            return round($rate * $ratio, 2);
        }
        return 0.0;
    }
}
