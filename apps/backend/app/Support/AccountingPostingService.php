<?php

namespace App\Support;

use App\Models\Account;
use App\Models\BusinessSetting;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountingPostingService
{
    public function __construct(private readonly JournalService $journals) {}

    public function postSaleConfirmed(SalesInvoice $invoice, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $ar = $this->accountId('accounting.ar_account');
        $revenue = $this->accountId('accounting.sales_revenue_account');
        $inventory = $this->accountId('accounting.inventory_account');
        $cogs = $this->accountId('accounting.cogs_account');
        if (! $ar || ! $revenue || ! $inventory || ! $cogs) {
            return $this->skip('sale_confirmed', $invoice);
        }

        $total = round((float) $invoice->total, 2);
        $cost = round((float) $invoice->items()->sum(DB::raw('quantity * cost_snapshot')), 2);
        $lines = [
            ['account_id' => $ar, 'debit' => $total, 'credit' => 0, 'description' => 'AR for sale', 'customer_id' => $invoice->customer_id],
            ['account_id' => $revenue, 'debit' => 0, 'credit' => $total, 'description' => 'Sales revenue'],
        ];
        if ($cost > 0) {
            $lines[] = ['account_id' => $cogs, 'debit' => $cost, 'credit' => 0, 'description' => 'COGS'];
            $lines[] = ['account_id' => $inventory, 'debit' => 0, 'credit' => $cost, 'description' => 'Inventory out'];
        }

        return $this->postOnce('auto:sale_confirmed', SalesInvoice::class, $invoice->id, "Sale confirmed {$invoice->invoice_no}", $lines, $userId, $entryDate ?? optional($invoice->invoice_date)->toDateString());
    }

    public function reverseSaleConfirmed(SalesInvoice $invoice, int $userId, string $reason, ?string $entryDate = null): ?JournalEntry
    {
        $original = JournalEntry::query()
            ->where('reference_type', SalesInvoice::class)
            ->where('reference_id', $invoice->id)
            ->where('memo', 'like', '[auto:sale_confirmed]%')
            ->where('status', 'posted')
            ->with('lines')
            ->first();
        if (! $original) {
            return null;
        }

        $existing = JournalEntry::query()
            ->where('reference_type', SalesInvoice::class)
            ->where('reference_id', $invoice->id)
            ->where('memo', 'like', '[auto:sale_cancelled]%')
            ->whereIn('status', ['posted', 'reversed'])
            ->first();
        if ($existing) {
            return $existing->status === 'posted' ? $existing : null;
        }

        $lines = $original->lines->map(fn ($l) => [
            'account_id' => $l->account_id,
            'debit' => (float) $l->credit,
            'credit' => (float) $l->debit,
            'description' => 'Reversal: '.($l->description ?? ''),
            'customer_id' => $l->customer_id,
            'supplier_id' => $l->supplier_id,
        ])->all();

        return $this->postOnce('auto:sale_cancelled', SalesInvoice::class, $invoice->id, "Sale cancelled {$invoice->invoice_no}: {$reason}", $lines, $userId, $entryDate ?? now()->toDateString());
    }

    public function postPaymentConfirmed(Payment $payment, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $ar = $this->accountId('accounting.ar_account');
        $cash = $this->accountId('accounting.cash_account');
        $bank = $this->accountId('accounting.bank_account');
        $debitAccount = $this->paymentDebitAccount($payment, $cash, $bank);
        if (! $ar || ! $debitAccount) {
            return $this->skip('payment_confirmed', $payment);
        }

        $amount = round((float) $payment->amount, 2);

        return $this->postOnce('auto:payment_confirmed', Payment::class, $payment->id, "Payment confirmed {$payment->payment_no}", [
            ['account_id' => $debitAccount, 'debit' => $amount, 'credit' => 0, 'description' => 'Cash/bank received'],
            ['account_id' => $ar, 'debit' => 0, 'credit' => $amount, 'description' => 'AR settled', 'customer_id' => $payment->customer_id],
        ], $userId, $entryDate ?? optional($payment->payment_date)->toDateString());
    }

    public function reversePayment(Payment $payment, int $userId, string $reason): ?JournalEntry
    {
        $original = JournalEntry::query()
            ->where('reference_type', Payment::class)
            ->where('reference_id', $payment->id)
            ->where('memo', 'like', '[auto:payment_confirmed]%')
            ->where('status', 'posted')
            ->first();
        if (! $original) {
            return null;
        }
        $existing = JournalEntry::query()->where('reference_type', Payment::class)->where('reference_id', $payment->id)->where('memo', 'like', '[auto:payment_reversed]%')->whereIn('status', ['posted', 'reversed'])->first();
        if ($existing) {
            return $existing->status === 'posted' ? $existing : null;
        }
        $rev = $this->journals->reverse($original, $userId, "[auto:payment_reversed] {$payment->payment_no}: {$reason}");
        // mark our reversal memo for idempotency
        JournalEntry::query()->where('id', $rev->id)->update(['memo' => "[auto:payment_reversed] {$payment->payment_no}: {$reason}"]);

        return $rev->fresh();
    }

    public function postSalesReturnConfirmed(SalesReturn $return, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $ar = $this->accountId('accounting.ar_account');
        $salesReturns = $this->accountId('accounting.sales_returns_account');
        $inventory = $this->accountId('accounting.inventory_account');
        $cogs = $this->accountId('accounting.cogs_account');
        if (! $ar || ! $salesReturns) {
            return $this->skip('sales_return_confirmed', $return);
        }

        $total = round((float) $return->total, 2);
        $lines = [
            ['account_id' => $salesReturns, 'debit' => $total, 'credit' => 0, 'description' => 'Sales return'],
            ['account_id' => $ar, 'debit' => 0, 'credit' => $total, 'description' => 'AR reduction', 'customer_id' => $return->customer_id],
        ];

        // Conservative: no COGS reversal unless configured; skipped for simplicity.
        // For sellable returns, reverse COGS/inventory conservatively if cogs/inventory accounts exist. Cost unknown accurately; skip if no cost.
        return $this->postOnce('auto:sales_return_confirmed', SalesReturn::class, $return->id, "Sales return confirmed {$return->return_no}", $lines, $userId, $entryDate ?? optional($return->return_date)->toDateString());
    }

    public function postPurchaseConfirmed(Purchase $purchase, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $ap = $this->accountId('accounting.ap_account');
        $inventory = $this->accountId('accounting.inventory_account');
        if (! $ap || ! $inventory) {
            return $this->skip('purchase_confirmed', $purchase);
        }

        $total = round((float) $purchase->total, 2);

        return $this->postOnce('auto:purchase_confirmed', Purchase::class, $purchase->id, "Purchase confirmed {$purchase->reference_no}", [
            ['account_id' => $inventory, 'debit' => $total, 'credit' => 0, 'description' => 'Inventory in'],
            ['account_id' => $ap, 'debit' => 0, 'credit' => $total, 'description' => 'AP for purchase', 'supplier_id' => $purchase->supplier_id],
        ], $userId, $entryDate ?? optional($purchase->purchase_date)->toDateString());
    }

    public function postPurchaseReturnConfirmed(PurchaseReturn $return, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $ap = $this->accountId('accounting.ap_account');
        $inventory = $this->accountId('accounting.inventory_account');
        if (! $ap || ! $inventory) {
            return $this->skip('purchase_return_confirmed', $return);
        }

        $total = round((float) $return->total, 2);

        return $this->postOnce('auto:purchase_return_confirmed', PurchaseReturn::class, $return->id, "Purchase return confirmed {$return->return_no}", [
            ['account_id' => $ap, 'debit' => $total, 'credit' => 0, 'description' => 'AP reduction', 'supplier_id' => $return->supplier_id],
            ['account_id' => $inventory, 'debit' => 0, 'credit' => $total, 'description' => 'Inventory out (return)'],
        ], $userId, $entryDate ?? optional($return->return_date)->toDateString());
    }

    public function postSupplierPaymentConfirmed(\App\Models\SupplierPayment $payment, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $ap = $this->accountId('accounting.ap_account');
        $cash = $this->accountId('accounting.cash_account');
        $bank = $this->accountId('accounting.bank_account');
        $creditAccount = $this->supplierPaymentCreditAccount($payment, $cash, $bank);
        if (! $ap || ! $creditAccount) {
            return $this->skip('supplier_payment_confirmed', $payment);
        }

        $amount = round((float) $payment->amount, 2);

        return $this->postOnce('auto:supplier_payment_confirmed', \App\Models\SupplierPayment::class, $payment->id, "Supplier payment confirmed {$payment->payment_no}", [
            ['account_id' => $ap, 'debit' => $amount, 'credit' => 0, 'description' => 'AP settled', 'supplier_id' => $payment->supplier_id],
            ['account_id' => $creditAccount, 'debit' => 0, 'credit' => $amount, 'description' => 'Cash/bank paid'],
        ], $userId, $entryDate ?? optional($payment->payment_date)->toDateString());
    }

    public function postSupplierRefundConfirmed(\App\Models\SupplierRefund $refund, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $ap = $this->accountId('accounting.ap_account');
        $cash = $this->accountId('accounting.cash_account');
        $bank = $this->accountId('accounting.bank_account');
        $debitAccount = $this->refundDebitAccount($refund, $cash, $bank);
        if (! $ap || ! $debitAccount) {
            return $this->skip('supplier_refund_confirmed', $refund);
        }

        $amount = round((float) $refund->amount, 2);
        return $this->postOnce('auto:supplier_refund_confirmed', \App\Models\SupplierRefund::class, $refund->id, "Supplier refund confirmed {$refund->refund_no}", [
            ['account_id' => $debitAccount, 'debit' => $amount, 'credit' => 0, 'description' => 'Cash/bank refund received from supplier'],
            ['account_id' => $ap, 'debit' => 0, 'credit' => $amount, 'description' => 'AP credit (supplier refund received)', 'supplier_id' => $refund->supplier_id],
        ], $userId, $entryDate ?? optional($refund->refund_date)->toDateString());
    }

    public function reverseSupplierRefund(\App\Models\SupplierRefund $refund, int $userId, string $reason, ?string $entryDate = null): ?JournalEntry
    {
        $original = JournalEntry::query()
            ->where('reference_type', \App\Models\SupplierRefund::class)
            ->where('reference_id', $refund->id)
            ->where('memo', 'like', '[auto:supplier_refund_confirmed]%')
            ->where('status', 'posted')
            ->with('lines')
            ->first();
        if (! $original) {
            return null;
        }

        $existing = JournalEntry::query()
            ->where('reference_type', \App\Models\SupplierRefund::class)
            ->where('reference_id', $refund->id)
            ->where('memo', 'like', '[auto:supplier_refund_reversed]%')
            ->whereIn('status', ['posted', 'reversed'])
            ->first();
        if ($existing) {
            return $existing->status === 'posted' ? $existing : null;
        }

        $lines = $original->lines->map(fn ($l) => [
            'account_id' => $l->account_id,
            'debit' => (float) $l->credit,
            'credit' => (float) $l->debit,
            'description' => 'Reversal: '.($l->description ?? ''),
            'customer_id' => $l->customer_id,
            'supplier_id' => $l->supplier_id,
        ])->all();

        return $this->postOnce('auto:supplier_refund_reversed', \App\Models\SupplierRefund::class, $refund->id, "Supplier refund {$refund->refund_no}: {$reason}", $lines, $userId, $entryDate ?? now()->toDateString());
    }

    public function postStockAdjustmentConfirmed(\App\Models\StockAdjustment $adjustment, float $signedValue, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $inventory = $this->accountId('accounting.inventory_account');
        $expense = $this->accountId('accounting.inventory_adjustment_expense_account');
        if (! $inventory || ! $expense || abs($signedValue) < 0.005) {
            return $this->skip('stock_adjustment_confirmed', $adjustment);
        }
        $amount = round(abs($signedValue), 2);
        $lines = $signedValue < 0
            ? [ // loss/write-off
                ['account_id' => $expense, 'debit' => $amount, 'credit' => 0, 'description' => 'Inventory adjustment/write-off loss'],
                ['account_id' => $inventory, 'debit' => 0, 'credit' => $amount, 'description' => 'Inventory decrease'],
            ]
            : [ // gain
                ['account_id' => $inventory, 'debit' => $amount, 'credit' => 0, 'description' => 'Inventory increase'],
                ['account_id' => $expense, 'debit' => 0, 'credit' => $amount, 'description' => 'Inventory adjustment gain reversal'],
            ];
        return $this->postOnce('auto:stock_adjustment_confirmed', \App\Models\StockAdjustment::class, $adjustment->id, "Stock adjustment {$adjustment->reference_no}", $lines, $userId, $entryDate ?? optional($adjustment->adjusted_at)->toDateString());
    }

    public function postStockCountConfirmed(\App\Models\StockCount $count, float $signedValue, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $inventory = $this->accountId('accounting.inventory_account');
        $expense = $this->accountId('accounting.inventory_adjustment_expense_account');
        if (! $inventory || ! $expense || abs($signedValue) < 0.005) {
            return $this->skip('stock_count_confirmed', $count);
        }
        $amount = round(abs($signedValue), 2);
        $lines = $signedValue < 0
            ? [
                ['account_id' => $expense, 'debit' => $amount, 'credit' => 0, 'description' => 'Stock count shortage/write-off'],
                ['account_id' => $inventory, 'debit' => 0, 'credit' => $amount, 'description' => 'Inventory decrease (stock count)'],
            ]
            : [
                ['account_id' => $inventory, 'debit' => $amount, 'credit' => 0, 'description' => 'Inventory increase (stock count)'],
                ['account_id' => $expense, 'debit' => 0, 'credit' => $amount, 'description' => 'Stock count gain reversal'],
            ];
        return $this->postOnce('auto:stock_count_confirmed', \App\Models\StockCount::class, $count->id, "Stock count {$count->reference_no}", $lines, $userId, $entryDate ?? optional($count->counted_at)->toDateString());
    }

    public function postTripShortageVariance(\App\Models\Trip $trip, float $shortageValue, int $userId, string $reason, ?string $entryDate = null): ?JournalEntry
    {
        $inventory = $this->accountId('accounting.inventory_account');
        $variance = $this->accountId('accounting.trip_shortage_variance_account');
        if (! $inventory || ! $variance || abs($shortageValue) < 0.005) {
            return $this->skip('trip_shortage_variance', $trip);
        }
        $amount = round(abs($shortageValue), 2);
        $lines = $shortageValue > 0
            ? [ // shortage/loss: DR variance expense, CR inventory
                ['account_id' => $variance, 'debit' => $amount, 'credit' => 0, 'description' => 'Trip shortage/variance expense'],
                ['account_id' => $inventory, 'debit' => 0, 'credit' => $amount, 'description' => 'Inventory shortage (trip settlement override)'],
            ]
            : [ // overage: DR inventory, CR variance
                ['account_id' => $inventory, 'debit' => $amount, 'credit' => 0, 'description' => 'Inventory overage (trip settlement override)'],
                ['account_id' => $variance, 'debit' => 0, 'credit' => $amount, 'description' => 'Trip overage/variance reversal'],
            ];
        return $this->postOnce('auto:trip_shortage_variance', \App\Models\Trip::class, $trip->id, "Trip shortage/variance {$trip->trip_no}: {$reason}", $lines, $userId, $entryDate ?? now()->toDateString());
    }

    public function postCommissionApproved(\App\Models\Commission $commission, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $expense = $this->accountId('accounting.commission_expense_account');
        $payable = $this->accountId('accounting.commission_payable_account');
        if (! $expense || ! $payable) return $this->skip('commission_approved', $commission);
        $amount = round((float) $commission->commission_amount, 2);
        if ($amount <= 0) return null;
        return $this->postOnce('auto:commission_approved', \App\Models\Commission::class, $commission->id, "Commission approved #{$commission->id}", [
            ['account_id' => $expense, 'debit' => $amount, 'credit' => 0, 'description' => 'Commission expense'],
            ['account_id' => $payable, 'debit' => 0, 'credit' => $amount, 'description' => 'Commission payable'],
        ], $userId, $entryDate ?? now()->toDateString());
    }

    public function postCommissionPaid(\App\Models\Commission $commission, int $userId, string $method = 'cash', ?string $entryDate = null): ?JournalEntry
    {
        $payable = $this->accountId('accounting.commission_payable_account');
        $cash = $this->accountId('accounting.cash_account');
        $bank = $this->accountId('accounting.bank_account');
        $credit = str_contains(strtolower($method), 'bank') || str_contains(strtolower($method), 'transfer') ? ($bank ?: $cash) : ($cash ?: $bank);
        if (! $payable || ! $credit) return $this->skip('commission_paid', $commission);
        $amount = round((float) $commission->commission_amount, 2);
        if ($amount <= 0) return null;
        return $this->postOnce('auto:commission_paid', \App\Models\Commission::class, $commission->id, "Commission paid #{$commission->id}", [
            ['account_id' => $payable, 'debit' => $amount, 'credit' => 0, 'description' => 'Commission payable settled'],
            ['account_id' => $credit, 'debit' => 0, 'credit' => $amount, 'description' => 'Cash/bank paid'],
        ], $userId, $entryDate ?? now()->toDateString());
    }

    public function postSalaryWagePaid(\App\Models\EmployeeSalaryPayment $payment, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $expense = $this->accountId('accounting.salaries_wages_expense_account');
        $cash = $this->accountId('accounting.cash_account');
        $bank = $this->accountId('accounting.bank_account');
        $method = strtolower((string) ($payment->payment_method ?? 'cash'));
        $credit = (str_contains($method, 'bank') || str_contains($method, 'transfer')) ? ($bank ?: $cash) : ($cash ?: $bank);
        $amount = round((float) $payment->net_amount, 2); // net of advance deductions
        if (! $expense || ! $credit || $amount <= 0) return $this->skip('salary_wage_paid', $payment);
        return $this->postOnce('auto:salary_wage_paid', \App\Models\EmployeeSalaryPayment::class, $payment->id, "Salary/wage paid #{$payment->id}", [
            ['account_id' => $expense, 'debit' => $amount, 'credit' => 0, 'description' => 'Salaries & wages expense (net of advance deduction)'],
            ['account_id' => $credit, 'debit' => 0, 'credit' => $amount, 'description' => 'Cash/bank paid'],
        ], $userId, $entryDate ?? optional($payment->paid_at)->toDateString());
    }

    public function postEmployeeAdvanceIssued(\App\Models\EmployeeAdvance $advance, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $advanceAccount = $this->accountId('accounting.employee_advance_account');
        $cash = $this->accountId('accounting.cash_account');
        $bank = $this->accountId('accounting.bank_account');
        $credit = $advance->bank_account_id ? ($bank ?: $cash) : ($cash ?: $bank);
        if (! $advanceAccount || ! $credit) return $this->skip('employee_advance_issued', $advance);
        $amount = round((float) $advance->amount, 2);
        return $this->postOnce('auto:employee_advance_issued', \App\Models\EmployeeAdvance::class, $advance->id, "Employee advance {$advance->advance_no}", [
            ['account_id' => $advanceAccount, 'debit' => $amount, 'credit' => 0, 'description' => 'Employee advance (asset)'],
            ['account_id' => $credit, 'debit' => 0, 'credit' => $amount, 'description' => 'Cash/bank paid'],
        ], $userId, $entryDate ?? optional($advance->advance_date)->toDateString());
    }

    public function postEmployeeAdvanceRecovered(\App\Models\EmployeeAdvance $advance, float $amount, int $userId, ?string $entryDate = null, ?string $reference = null): ?JournalEntry
    {
        $advanceAccount = $this->accountId('accounting.employee_advance_account');
        $expense = $this->accountId('accounting.salaries_wages_expense_account');
        if (! $advanceAccount || ! $expense) return $this->skip('employee_advance_recovered', $advance);
        $amount = round($amount, 2);
        if ($amount <= 0) return null;
        $ref = $reference ?: ('recovery-'.now()->format('YmdHis'));
        $existing = JournalEntry::query()->where('reference_type', \App\Models\EmployeeAdvance::class)->where('reference_id', $advance->id)->where('memo', 'like', "[auto:employee_advance_recovered:{$ref}]%")->where('status','posted')->first();
        if ($existing) return $existing;
        return $this->journals->post([
            'entry_date' => $entryDate ?: now()->toDateString(),
            'reference_type' => \App\Models\EmployeeAdvance::class,
            'reference_id' => $advance->id,
            'memo' => "[auto:employee_advance_recovered:{$ref}] Advance recovery {$advance->advance_no}",
            'posted_by' => $userId,
        ], [
            ['account_id' => $expense, 'debit' => $amount, 'credit' => 0, 'description' => 'Salaries/wages expense (advance deduction)'],
            ['account_id' => $advanceAccount, 'debit' => 0, 'credit' => $amount, 'description' => 'Employee advance recovered'],
        ]);
    }

    public function reverseCommissionApproval(\App\Models\Commission $commission, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $original = JournalEntry::query()
            ->where('reference_type', \App\Models\Commission::class)
            ->where('reference_id', $commission->id)
            ->where('memo', 'like', '[auto:commission_approved]%')
            ->where('status', 'posted')
            ->with('lines')
            ->first();
        if (! $original) return null;
        $existing = JournalEntry::query()
            ->where('reference_type', \App\Models\Commission::class)
            ->where('reference_id', $commission->id)
            ->where('memo', 'like', '[auto:commission_approval_reversed]%')
            ->whereIn('status', ['posted', 'reversed'])
            ->first();
        if ($existing) return $existing->status === 'posted' ? $existing : null;
        $lines = $original->lines->map(fn ($l) => [
            'account_id' => $l->account_id,
            'debit' => (float) $l->credit,
            'credit' => (float) $l->debit,
            'description' => 'Reversal: '.($l->description ?? ''),
        ])->all();
        return $this->postOnce('auto:commission_approval_reversed', \App\Models\Commission::class, $commission->id, "Commission approval reversed #{$commission->id}", $lines, $userId, $entryDate ?? now()->toDateString());
    }

    public function reverseCommissionPaid(\App\Models\Commission $commission, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $original = JournalEntry::query()
            ->where('reference_type', \App\Models\Commission::class)
            ->where('reference_id', $commission->id)
            ->where('memo', 'like', '[auto:commission_paid]%')
            ->where('status', 'posted')
            ->with('lines')
            ->first();
        if (! $original) return null;
        $existing = JournalEntry::query()
            ->where('reference_type', \App\Models\Commission::class)
            ->where('reference_id', $commission->id)
            ->where('memo', 'like', '[auto:commission_payout_reversed]%')
            ->whereIn('status', ['posted', 'reversed'])
            ->first();
        if ($existing) return $existing->status === 'posted' ? $existing : null;
        $lines = $original->lines->map(fn ($l) => [
            'account_id' => $l->account_id,
            'debit' => (float) $l->credit,
            'credit' => (float) $l->debit,
            'description' => 'Reversal: '.($l->description ?? ''),
        ])->all();
        return $this->postOnce('auto:commission_payout_reversed', \App\Models\Commission::class, $commission->id, "Commission payout reversed #{$commission->id}", $lines, $userId, $entryDate ?? now()->toDateString());
    }

    private function refundDebitAccount(\App\Models\SupplierRefund $refund, ?int $cash, ?int $bank): ?int
    {
        $method = $refund->paymentMethod ?: ($refund->payment_method_id ? PaymentMethod::query()->find($refund->payment_method_id) : null);
        $name = strtolower((string) ($method?->name ?? ''));
        if ($bank && (str_contains($name, 'bank') || str_contains($name, 'transfer') || str_contains($name, 'easypaisa') || str_contains($name, 'jazz'))) {
            return $bank;
        }

        return $cash ?: $bank;
    }

    private function postOnce(string $event, string $refType, int $refId, string $memo, array $lines, int $userId, ?string $entryDate = null): ?JournalEntry
    {
        $existing = JournalEntry::query()->where('reference_type', $refType)->where('reference_id', $refId)->where('memo', 'like', "[{$event}]%")->where('status', 'posted')->first();
        if ($existing) {
            return $existing;
        }

        return $this->journals->post([
            'entry_date' => $entryDate ?: now()->toDateString(),
            'reference_type' => $refType,
            'reference_id' => $refId,
            'memo' => "[{$event}] {$memo}",
            'posted_by' => $userId,
        ], $lines);
    }

    private function accountId(string $key): ?int
    {
        $val = BusinessSetting::query()->where('key', $key)->value('value');
        if (! $val) {
            return null;
        }
        $id = (int) $val;

        return Account::query()->where('id', $id)->where('is_active', true)->exists() ? $id : null;
    }

    private function paymentDebitAccount(Payment $payment, ?int $cash, ?int $bank): ?int
    {
        // Conservative: default to cash unless payment method name hints bank/transfer.
        $method = $payment->payment_method_id ? PaymentMethod::query()->find($payment->payment_method_id) : null;
        $name = strtolower((string) ($method?->name ?? ''));
        if ($bank && (str_contains($name, 'bank') || str_contains($name, 'transfer') || str_contains($name, 'easypaisa') || str_contains($name, 'jazz'))) {
            return $bank;
        }

        return $cash ?: $bank;
    }

    private function supplierPaymentCreditAccount(\App\Models\SupplierPayment $payment, ?int $cash, ?int $bank): ?int
    {
        $method = $payment->payment_method_id ? PaymentMethod::query()->find($payment->payment_method_id) : null;
        $name = strtolower((string) ($method?->name ?? ''));
        if ($bank && (str_contains($name, 'bank') || str_contains($name, 'transfer') || str_contains($name, 'easypaisa') || str_contains($name, 'jazz'))) {
            return $bank;
        }

        return $cash ?: $bank;
    }

    private function skip(string $event, object $model): null
    {
        Log::warning("Accounting auto-post skipped: {$event}", ['model' => get_class($model), 'id' => $model->id ?? null]);

        return null;
    }
}
