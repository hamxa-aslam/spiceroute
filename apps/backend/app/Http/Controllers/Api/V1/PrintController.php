<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Quotation;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierRefund;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\TripReturnVerification;
use App\Models\LoadingSheetItem;
use App\Models\Commission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PrintController extends Controller
{
    public function invoice(SalesInvoice $salesInvoice): View
    {
        Gate::authorize('sales.view');
        $salesInvoice->load(['customer', 'items.variant.product', 'warehouse', 'stockLocation']);

        return view('print.invoice', ['invoice' => $salesInvoice]);
    }

    public function deliveryNote(SalesInvoice $salesInvoice): View
    {
        Gate::authorize('sales.view');
        $salesInvoice->load(['customer', 'items.variant.product', 'warehouse', 'stockLocation']);

        return view('print.delivery-note', ['invoice' => $salesInvoice]);
    }

    public function customerStatement(Request $request, Customer $customer): View
    {
        Gate::authorize('reports.view');
        $invoices = SalesInvoice::query()->where('customer_id', $customer->id)->orderBy('invoice_date')->get();
        $returns = SalesReturn::query()->where('customer_id', $customer->id)->orderBy('returned_at')->get();
        $payments = Payment::query()->where('customer_id', $customer->id)->orderBy('received_at')->get();
        $opening = (float) $customer->opening_balance;
        $invoiced = (float) $invoices->where('status', 'confirmed')->sum('total');
        $returned = (float) $returns->where('status', 'confirmed')->sum('total');
        $paid = (float) $payments->where('status', 'confirmed')->sum('amount');
        $closing = round($opening + $invoiced - $returned - $paid, 2);

        return view('print.customer-statement', compact('customer', 'invoices', 'returns', 'payments', 'opening', 'invoiced', 'returned', 'paid', 'closing'));
    }

    public function supplierStatement(Request $request, Supplier $supplier): View
    {
        Gate::authorize('reports.view');
        $purchases = Purchase::query()->where('supplier_id', $supplier->id)->orderBy('purchase_date')->get();
        $returns = PurchaseReturn::query()->where('supplier_id', $supplier->id)->orderBy('returned_at')->get();
        $payments = SupplierPayment::query()->where('supplier_id', $supplier->id)->orderBy('paid_at')->get();
        $refunds = SupplierRefund::query()->where('supplier_id', $supplier->id)->orderBy('received_at')->get();
        $opening = (float) $supplier->opening_balance;
        $purchased = (float) $purchases->where('status', 'confirmed')->sum('total');
        $returnedAmt = (float) $returns->where('status', 'confirmed')->sum('total');
        $paid = (float) $payments->where('status', 'confirmed')->sum('amount');
        $refundReceived = (float) $refunds->where('status', 'confirmed')->sum('amount');
        // Return confirm reduces AP (credit). Actual cash/bank refund received reverses that credit (AP increases) because cash was received instead.
        $closing = round($opening + $purchased - $returnedAmt - $paid + $refundReceived, 2);

        return view('print.supplier-statement', compact('supplier', 'purchases', 'returns', 'payments', 'refunds', 'opening', 'purchased', 'returnedAmt', 'paid', 'refundReceived', 'closing'));
    }

    public function paymentReceipt(Payment $payment): View
    {
        Gate::authorize('payments.view');
        $payment->load(['customer', 'invoice', 'paymentMethod', 'allocations.invoice']);

        return view('print.payment-receipt', ['payment' => $payment]);
    }

    public function supplierPaymentReceipt(SupplierPayment $supplierPayment): View
    {
        Gate::authorize('payments.view');
        $supplierPayment->load(['supplier', 'purchase', 'paymentMethod']);

        return view('print.supplier-payment-receipt', ['payment' => $supplierPayment]);
    }

    public function supplierRefundReceipt(SupplierRefund $supplierRefund): View
    {
        Gate::authorize('payments.view');
        $supplierRefund->load(['supplier', 'purchase', 'purchaseReturn', 'paymentMethod']);

        return view('print.supplier-refund-receipt', ['refund' => $supplierRefund]);
    }

    public function salesReturn(SalesReturn $salesReturn): View
    {
        Gate::authorize('sales.view');
        $salesReturn->load(['customer', 'invoice', 'items.variant.product']);

        return view('print.sales-return', ['salesReturn' => $salesReturn]);
    }

    public function quotation(Quotation $quotation): View
    {
        Gate::authorize('sales.view');
        $quotation->load(['customer', 'warehouse', 'items.variant.product']);

        return view('print.quotation', ['quotation' => $quotation]);
    }

    public function tripSettlement(Trip $trip): View
    {
        Gate::authorize('trips.settle');

        $trip->load(['warehouse', 'vehicle', 'salesmen.employee', 'settlement', 'loadingSheets.items.variant.product', 'expenses']);

        $loaded = (float) LoadingSheetItem::query()
            ->whereHas('loadingSheet', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'approved'))
            ->sum('quantity');
        $verifications = TripReturnVerification::query()->with('variant.product')->where('trip_id', $trip->id)->get();
        $soldQty = (float) $verifications->sum('sold_qty');
        $sellableReturned = (float) $verifications->sum('sellable_returned_qty');
        $damagedReturned = (float) $verifications->sum('damaged_returned_qty');
        $expiredReturned = (float) $verifications->sum('expired_returned_qty');
        $missingQty = (float) $verifications->sum('missing_qty');
        $accounted = $soldQty + $sellableReturned + $damagedReturned + $expiredReturned + $missingQty;
        $difference = round($loaded - $accounted, 3);

        $invoices = SalesInvoice::query()->where('trip_id', $trip->id)->where('status', 'confirmed')->get();
        $totalSales = (float) $invoices->sum('total');
        $cashCollected = (float) $invoices->sum('paid_amount');
        $creditSales = (float) $invoices->sum('balance');
        $expensesTotal = (float) TripExpense::query()->where('trip_id', $trip->id)->sum('amount');
        $commissionPayable = (float) Commission::query()
            ->whereHas('invoice', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'confirmed'))
            ->whereIn('status', ['pending', 'earned', 'approved'])
            ->sum('commission_amount');

        return view('print.trip-settlement', [
            'trip' => $trip,
            'verifications' => $verifications,
            'summary' => [
                'loaded_qty' => round($loaded, 3),
                'sold_qty' => round($soldQty, 3),
                'sellable_returned_qty' => round($sellableReturned, 3),
                'damaged_returned_qty' => round($damagedReturned, 3),
                'expired_returned_qty' => round($expiredReturned, 3),
                'missing_qty' => round($missingQty, 3),
                'difference_qty' => $difference,
                'total_sales' => round($totalSales, 2),
                'cash_collected' => round($cashCollected, 2),
                'credit_sales' => round($creditSales, 2),
                'expenses_total' => round($expensesTotal, 2),
                'commission_payable' => round($commissionPayable, 2),
            ],
        ]);
    }

    public function report(Request $request, string $report): View
    {
        Gate::authorize('reports.view');

        $map = [
            'sales' => 'sales',
            'sales-breakdown' => 'salesBreakdown',
            'discounts' => 'discounts',
            'credit-sales' => 'creditSales',
            'sales-returns' => 'salesReturns',
            'inventory' => 'inventory',
            'inventory-by-warehouse' => 'inventoryByWarehouse',
            'inventory-by-vehicle' => 'inventoryByVehicle',
            'damaged-stock' => 'damagedStock',
            'low-stock' => 'lowStock',
            'inventory-expiry' => 'inventoryExpiry',
            'inventory-discrepancies' => 'inventoryDiscrepancies',
            'stock-movements' => 'stockMovements',
            'receivables' => 'receivables',
            'payables' => 'payables',
            'profitability' => 'profitability',
            'employees' => 'employees',
            'employee-advances' => 'employeeAdvances',
            'commissions' => 'commissions',
            'trips' => 'trips',
            'trip-profitability' => 'tripProfitability',
            'loading-report' => 'loadingReport',
            'trip-returns' => 'tripReturns',
            'settlement-history' => 'settlementHistory',
            'expenses' => 'expenses',
            'customer-statement' => 'customerStatement',
            'supplier-statement' => 'supplierStatement',
            'trial-balance' => 'trialBalance',
            'profit-loss' => 'profitLoss',
            'balance-sheet' => 'balanceSheet',
            'cash-bank' => 'cashBank',
            'receivables-drilldown' => 'receivablesDrilldown',
            'payables-drilldown' => 'payablesDrilldown',
        ];

        abort_unless(isset($map[$report]), 404, 'Unknown report.');
        $method = $map[$report];
        $controller = app(\App\Http\Controllers\Api\V1\ReportController::class);
        $response = $controller->{$method}($request);
        $payload = $response->getData(true);

        $rows = $payload['data'] ?? [];
        if (!is_array($rows)) {
            $rows = [];
        }
        $summary = $payload['summary'] ?? [];
        // Summary-only/object-shaped report payloads.
        if (is_array($rows) && !array_is_list($rows)) {
            $isScalarObject = !empty($rows) && collect($rows)->every(fn ($v) => is_scalar($v) || $v === null);
            if ($isScalarObject) {
                $summary = empty($summary) ? $rows : $summary;
                $rows = [];
            } else {
                $rows = collect($rows)->map(fn ($v, $k) => ['key' => $k, 'value' => is_scalar($v) || $v === null ? $v : json_encode($v)])->values()->all();
            }
        }
        if (!is_array($summary)) {
            $summary = [];
        }
        if (is_array($summary) && array_is_list($summary) && !empty($summary) && is_array($summary[0])) {
            if (empty($rows)) {
                $rows = $summary;
            }
            $summary = [];
        }

        $title = ucwords(str_replace(['-', '_'], ' ', $report));
        $filters = $payload['filters'] ?? $request->only(['from', 'to', 'customer_id', 'supplier_id', 'warehouse_id', 'product_id', 'trip_id', 'as_of']);

        return view('print.report', [
            'title' => $title,
            'reportKey' => $report,
            'filters' => is_array($filters) ? $filters : [],
            'summary' => is_array($summary) ? $summary : [],
            'rows' => $rows,
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
