<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\CashAccount;
use App\Models\Category;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Expense;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\LoadingSheet;
use App\Models\TripReturnVerification;
use App\Models\JournalLine;
use App\Models\LoadingSheetItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesReturn;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\TripSettlement;
use App\Models\Vehicle;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');
        $from = $request->query('from');
        $to = $request->query('to');

        $salesQ = SalesInvoice::query()->where('status', 'confirmed');
        $returnsQ = SalesReturn::query()->where('status', 'confirmed');
        $paymentsQ = Payment::query()->where('status', 'confirmed');
        $purchasesQ = Purchase::query()->where('status', 'confirmed');
        $expensesQ = Expense::query()->where('status', 'paid');
        if ($from) { $salesQ->whereDate('invoice_date', '>=', $from); $returnsQ->whereDate('returned_at', '>=', $from); $paymentsQ->whereDate('received_at', '>=', $from); $purchasesQ->whereDate('purchase_date', '>=', $from); $expensesQ->whereDate('expense_date', '>=', $from); }
        if ($to) { $salesQ->whereDate('invoice_date', '<=', $to); $returnsQ->whereDate('returned_at', '<=', $to); $paymentsQ->whereDate('received_at', '<=', $to); $purchasesQ->whereDate('purchase_date', '<=', $to); $expensesQ->whereDate('expense_date', '<=', $to); }

        $salesTotal = (float) (clone $salesQ)->sum('total');
        $salesCount = (clone $salesQ)->count();
        $salesPaid = (float) (clone $salesQ)->sum('paid_amount');
        $collections = (float) $paymentsQ->sum('amount');
        $receivables = $this->receivablesTotal();
        $payables = $this->payablesTotal();
        $inventoryValue = (float) InventoryBalance::query()->selectRaw('COALESCE(SUM(quantity * average_cost),0) as v')->value('v');
        $expenseTotal = (float) $expensesQ->sum('amount');
        $cashBank = $this->cashBankTotal();
        $openTrips = Trip::query()->whereNotIn('status', ['settled', 'cancelled'])->count();
        $returnsTotal = (float) $returnsQ->sum('total');
        $purchaseTotal = (float) $purchasesQ->sum('total');

        return response()->json([
            'data' => [
                'sales_total' => round($salesTotal, 2),
                'sales_count' => $salesCount,
                'sales_paid' => round($salesPaid, 2),
                'collected' => round($collections, 2),
                'receivables' => round($receivables, 2),
                'payables' => round($payables, 2),
                'inventory_value' => round($inventoryValue, 2),
                'cash_bank' => round($cashBank, 2),
                'open_trips' => $openTrips,
                'expenses_paid' => round($expenseTotal, 2),
                'purchases_total' => round($purchaseTotal, 2),
                'gross_sales_minus_returns' => round($salesTotal - $returnsTotal, 2),
                'net_profit_estimate' => round(($salesTotal - $returnsTotal) - $expenseTotal, 2),
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }

    public function sales(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $invoices = $this->filteredInvoices($request);

        $returns = SalesReturn::query()->where('status', 'confirmed')
            ->when($request->filled('from'), fn ($q) => $q->whereDate('returned_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('returned_at', '<=', $request->query('to')));

        return response()->json([
            'data' => [
                'invoice_count' => (clone $invoices)->count(),
                'total' => round((float) (clone $invoices)->sum('total'), 2),
                'paid' => round((float) (clone $invoices)->sum('paid_amount'), 2),
                'balance' => round((float) (clone $invoices)->sum('balance'), 2),
                'discount_total' => round((float) (clone $invoices)->sum('discount'), 2),
                'credit_sales_total' => round((float) (clone $invoices)->where('balance', '>', 0)->sum('balance'), 2),
                'returns_total' => round((float) (clone $returns)->sum('total'), 2),
            ],
        ]);
    }

    /**
     * Sales breakdown by a chosen dimension (PRD §16.2): product, category,
     * variant, customer, distributor, salesman, trip, warehouse, day or month.
     * Supports date/customer/salesman/trip/warehouse/product/category/variant
     * filters (PRD §16.7).
     */
    public function salesBreakdown(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $dimension = (string) $request->query('dimension', 'product');
        $allowed = ['product', 'category', 'variant', 'customer', 'distributor', 'salesman', 'trip', 'warehouse', 'day', 'week', 'month'];
        if (! in_array($dimension, $allowed, true)) {
            abort(422, 'Unknown sales breakdown dimension.');
        }

        $rows = $this->salesBreakdownRows($request, $dimension);

        return response()->json([
            'data' => [
                'dimension' => $dimension,
                'rows' => $rows->values(),
                'total_revenue' => round((float) $rows->sum('revenue'), 2),
                'total_quantity' => round((float) $rows->sum('quantity'), 3),
                'total_discount' => round((float) $rows->sum('discount'), 2),
                'total_cogs' => round((float) $rows->sum('cogs'), 2),
            ],
        ]);
    }

    /**
     * Discount report (PRD §16.2): confirmed invoices carrying a header
     * discount, with the invoice-level discount total.
     */
    public function discounts(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->discountRows($request);

        return response()->json(['data' => [
            'rows' => $rows,
            'total_discount' => round((float) $rows->sum('discount'), 2),
            'invoice_count' => $rows->count(),
        ]]);
    }

    /**
     * Credit sales report (PRD §16.2): confirmed invoices with an unpaid
     * balance.
     */
    public function creditSales(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->creditSalesRows($request);

        return response()->json(['data' => [
            'rows' => $rows,
            'total_outstanding' => round((float) $rows->sum('balance'), 2),
            'invoice_count' => $rows->count(),
        ]]);
    }

    public function inventory(): JsonResponse
    {
        Gate::authorize('reports.view');

        $balances = InventoryBalance::query();

        return response()->json([
            'data' => [
                'sku_locations' => (clone $balances)->count(),
                'total_quantity' => round((float) (clone $balances)->sum('quantity'), 3),
                'total_value' => round((float) InventoryBalance::query()->selectRaw('COALESCE(SUM(quantity * average_cost),0) as v')->value('v'), 2),
            ],
        ]);
    }

    public function inventoryByWarehouse(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');
        $rows = $this->inventoryByWarehouseRows($request)->all();
        return response()->json([
            'summary' => [
                'count' => count($rows),
                'total_quantity' => round((float) collect($rows)->sum('quantity_on_hand'), 3),
                'total_value' => round((float) collect($rows)->sum('stock_value'), 2),
            ],
            'filters' => [
                'warehouse_id' => $request->query('warehouse_id'),
                'product_id' => $request->query('product_id'),
            ],
            'data' => $rows,
        ]);
    }

    /**
     * Stock carried on vehicles (PRD §16.3 "stock by vehicle"). A vehicle
     * stock location is a first-class stock location, so this is the same
     * ledger balance data as the warehouse report, grouped by vehicle.
     */
    public function inventoryByVehicle(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->inventoryLocationTypeRows('vehicle', $request);

        return response()->json(['data' => [
            'rows' => $rows,
            'total_quantity' => round((float) $rows->sum('quantity'), 3),
            'total_value' => round((float) $rows->sum('value'), 2),
        ]]);
    }

    /**
     * Damaged stock report (PRD §16.3). Damaged goods are held in dedicated
     * damaged stock locations until written off, so this reports their live
     * balances instead of inferring damage from free-text reasons.
     */
    public function damagedStock(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->inventoryLocationTypeRows('damaged', $request);

        return response()->json(['data' => [
            'rows' => $rows,
            'total_quantity' => round((float) $rows->sum('quantity'), 3),
            'total_value' => round((float) $rows->sum('value'), 2),
        ]]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function inventoryLocationTypeRows(string $type, Request $request): Collection
    {
        return InventoryBalance::query()
            ->with(['stockLocation.vehicle', 'stockLocation.warehouse', 'variant.product'])
            ->whereHas('stockLocation', fn ($q) => $q->where('type', $type))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->whereHas('stockLocation', fn ($l) => $l->where('warehouse_id', $request->integer('warehouse_id'))))
            ->when($request->filled('product_id'), fn ($q) => $q->whereHas('variant', fn ($v) => $v->where('product_id', $request->integer('product_id'))))
            ->get()
            ->map(fn (InventoryBalance $b) => [
                'vehicle' => $b->stockLocation?->vehicle?->name,
                'location' => $b->stockLocation?->name,
                'warehouse' => $b->stockLocation?->warehouse?->name,
                'product' => $b->variant?->product?->name,
                'variant' => $b->variant?->name,
                'quantity' => round((float) $b->quantity, 3),
                'average_cost' => round((float) $b->average_cost, 2),
                'value' => round((float) $b->quantity * (float) $b->average_cost, 2),
            ])
            ->values();
    }

    public function inventoryValuation(): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = InventoryBalance::query()
            ->with(['stockLocation', 'variant.product.category'])
            ->get()
            ->map(fn (InventoryBalance $b) => [
                'location' => $b->stockLocation?->name,
                'location_id' => $b->stock_location_id,
                'product' => $b->variant?->product?->name,
                'variant' => $b->variant?->name,
                'variant_id' => $b->variant_id,
                'category' => $b->variant?->product?->category?->name,
                'quantity' => round((float) $b->quantity, 3),
                'average_cost' => round((float) $b->average_cost, 2),
                'value' => round((float) $b->quantity * (float) $b->average_cost, 2),
                'track_batch' => (bool) ($b->variant?->product?->track_batch ?? false),
                'track_expiry' => (bool) ($b->variant?->product?->track_expiry ?? false),
            ])
            ->values();

        $expiring = \App\Models\InventoryMovement::query()
            ->select([
                'stock_location_id',
                'variant_id',
                'batch_no',
                'expiry_date',
                \Illuminate\Support\Facades\DB::raw('SUM(quantity) as quantity'),
            ])
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())
            ->with(['stockLocation:id,name', 'variant:id,product_id,name', 'variant.product:id,name'])
            ->groupBy('stock_location_id', 'variant_id', 'batch_no', 'expiry_date')
            ->havingRaw('SUM(quantity) > 0')
            ->orderBy('expiry_date')
            ->limit(100)
            ->get()
            ->map(fn ($m) => [
                'location' => $m->stockLocation?->name,
                'product' => $m->variant?->product?->name,
                'variant' => $m->variant?->name,
                'batch_no' => $m->batch_no,
                'expiry_date' => $m->expiry_date?->toDateString(),
                'quantity' => round((float) $m->quantity, 3),
            ])
            ->values();

        return response()->json([
            'data' => [
                'total_value' => round((float) $rows->sum('value'), 2),
                'rows' => $rows,
                'expiring_or_recent_batches' => $expiring,
            ],
        ]);
    }

    /**
     * Expense summary report (PRD §16.6). Summarises approved/paid expenses by
     * category (default) or month, with date and category filters.
     */
    public function expenses(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['data' => $this->expenseSummaryData($request)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function expenseSummaryData(Request $request): array
    {
        $rows = Expense::query()
            ->when($request->filled('from'), fn ($q) => $q->whereDate('expense_date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('expense_date', '<=', $request->query('to')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->query('category')))
            ->when(
                $request->filled('status'),
                fn ($q) => $q->where('status', $request->query('status')),
                fn ($q) => $q->whereIn('status', ['approved', 'paid']),
            )
            ->get();

        $groupBy = $request->query('group_by') === 'month' ? 'month' : 'category';
        $grouped = $rows
            ->groupBy(fn (Expense $expense) => $groupBy === 'month'
                ? ($expense->expense_date?->format('Y-m') ?? '—')
                : ($expense->category ?: 'Uncategorised'))
            ->map(fn (Collection $group, string $label) => [
                'label' => $label,
                'expense_count' => $group->count(),
                'amount' => round((float) $group->sum('amount'), 2),
            ])
            ->sortByDesc('amount')
            ->values();

        return [
            'group_by' => $groupBy,
            'rows' => $grouped,
            'total_amount' => round((float) $rows->sum('amount'), 2),
            'expense_count' => $rows->count(),
        ];
    }

    public function receivables(): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['data' => $this->receivablesData()]);
    }

    public function payables(): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['data' => $this->payablesData()]);
    }

    public function profitability(): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['data' => $this->profitabilityData()]);
    }

    public function employees(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['data' => $this->employeesData($request->query('from'), $request->query('to'))]);
    }

    /**
     * Employee advances report (PRD §16.4): issuance, recovery and outstanding
     * balance per advance with optional employee/date/status filters.
     */
    public function employeeAdvances(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->employeeAdvancesData($request);

        return response()->json([
            'data' => [
                'rows' => $rows,
                'total_advanced' => round((float) $rows->sum('amount'), 2),
                'total_recovered' => round((float) $rows->sum('recovered_amount'), 2),
                'total_outstanding' => round((float) $rows->sum('balance'), 2),
            ],
        ]);
    }

    public function trips(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['data' => $this->tripsData($request)]);
    }

    /**
     * Inventory expiry report (PRD §16.3): expired and near-expiry batch stock
     * derived from the append-only movement ledger.
     */
    public function inventoryExpiry(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->inventoryExpiryRows($request);

        return response()->json(['data' => [
            'rows' => $rows,
            'expired_count' => $rows->where('status', 'expired')->count(),
            'near_expiry_count' => $rows->where('status', 'near_expiry')->count(),
            'total_quantity' => round((float) $rows->sum('quantity'), 3),
        ]]);
    }

    /**
     * Inventory discrepancy / stock adjustment history report (PRD §16.3).
     */
    public function inventoryDiscrepancies(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->inventoryDiscrepancyRows($request);

        return response()->json(['data' => [
            'rows' => $rows,
            'adjustment_count' => $rows->count(),
            'total_adjusted_quantity' => round((float) $rows->sum('adjusted_quantity'), 3),
        ]]);
    }

    /**
     * Commission earned/paid/liability report (PRD §16.4). Uses existing
     * commission records; the exact commission basis remains the documented
     * BD-004 owner decision.
     */
    public function commissions(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->commissionRows($request);

        return response()->json(['data' => [
            'rows' => $rows,
            'total_commission' => round((float) $rows->sum('commission_amount'), 2),
            'paid_commission' => round((float) $rows->where('status', 'paid')->sum('commission_amount'), 2),
            'pending_commission' => round((float) $rows->whereIn('status', ['earned', 'approved'])->sum('commission_amount'), 2),
        ]]);
    }

    /**
     * Trip profitability report (PRD §16.5): sales, COGS, expenses (including
     * fuel), returns and settlement state per trip.
     */
    public function tripProfitability(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->tripProfitabilityRows($request);

        return response()->json(['data' => [
            'rows' => $rows,
            'total_sales' => round((float) $rows->sum('sales_total'), 2),
            'total_cogs' => round((float) $rows->sum('cogs'), 2),
            'total_expenses' => round((float) $rows->sum('expenses_total'), 2),
            'total_fuel' => round((float) $rows->sum('fuel_expenses'), 2),
            'total_gross_profit' => round((float) $rows->sum('gross_profit'), 2),
        ]]);
    }

    /**
     * Filter option lists for the reports UI (PRD §16.7). Scoped to
     * reports.view so report viewers do not need management permissions.
     */
    public function salesReturns(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->salesReturnRows($request)->all();

        return response()->json([
            'summary' => [
                'count' => count($rows),
                'total' => round((float) collect($rows)->sum('total'), 2),
            ],
            'filters' => [
                'from' => $request->query('from'),
                'to' => $request->query('to'),
                'customer_id' => $request->query('customer_id'),
                'status' => $request->query('status'),
            ],
            'data' => $rows,
        ]);
    }

    public function stockMovements(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->stockMovementRows($request)->all();

        return response()->json([
            'summary' => [
                'count' => count($rows),
                'qty_in' => round((float) collect($rows)->where('quantity', '>', 0)->sum('quantity'), 3),
                'qty_out' => round(abs((float) collect($rows)->where('quantity', '<', 0)->sum('quantity')), 3),
            ],
            'filters' => [
                'from' => $request->query('from'),
                'to' => $request->query('to'),
                'warehouse_id' => $request->query('warehouse_id'),
                'product_id' => $request->query('product_id'),
                'movement_type' => $request->query('movement_type'),
            ],
            'data' => $rows,
        ]);
    }

    public function settlementHistory(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->settlementHistoryRows($request)->all();

        return response()->json([
            'summary' => [
                'count' => count($rows),
                'cash_collected' => round((float) collect($rows)->sum('cash_collected'), 2),
                'credit_sales' => round((float) collect($rows)->sum('credit_sales'), 2),
                'variance' => round((float) collect($rows)->sum('variance'), 2),
            ],
            'filters' => [
                'from' => $request->query('from'),
                'to' => $request->query('to'),
                'trip_id' => $request->query('trip_id'),
                'status' => $request->query('status'),
            ],
            'data' => $rows,
        ]);
    }

    public function filterOptions(): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['data' => [
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'salesmen' => Employee::query()->orderBy('name')->get(['id', 'name', 'employee_no']),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'trips' => Trip::query()->orderByDesc('id')->limit(300)->get(['id', 'trip_no']),
            'vehicles' => Vehicle::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]]);
    }

    public function export(string $type): StreamedResponse
    {
        Gate::authorize('reports.export');

        $request = request();

        $rows = match ($type) {
            'sales' => $this->salesExportRows($request),
            'inventory' => $this->inventoryExportRows(),
            'inventory-by-vehicle' => $this->inventoryLocationTypeRows('vehicle', $request)->all(),
            'damaged-stock' => $this->inventoryLocationTypeRows('damaged', $request)->all(),
            'receivables' => $this->receivablesData()['customers']->values()->all(),
            'payables' => $this->payablesData()['suppliers']->values()->all(),
            'receivables-drilldown' => $this->receivablesData()['customers']->values()->all(),
            'payables-drilldown' => $this->payablesData()['suppliers']->values()->all(),
            'profitability' => [$this->profitabilityData()],
            'employees' => $this->employeesData()->values()->all(),
            'employee-advances' => $this->employeeAdvancesData($request)->values()->all(),
            'trips' => $this->tripsData()->values()->all(),
            'sales-breakdown' => $this->salesBreakdownRows($request)->all(),
            'discounts' => $this->discountRows($request)->all(),
            'credit-sales' => $this->creditSalesRows($request)->all(),
            'inventory-expiry' => $this->inventoryExpiryRows($request)->all(),
            'inventory-discrepancies' => $this->inventoryDiscrepancyRows($request)->all(),
            'commissions' => $this->commissionRows($request)->all(),
            'trip-profitability' => $this->tripProfitabilityRows($request)->all(),
            'expenses' => $this->expenseSummaryData($request)['rows']->all(),
            'sales-returns' => $this->salesReturnRows($request)->all(),
            'stock-movements' => $this->stockMovementRows($request)->all(),
            'settlement-history' => $this->settlementHistoryRows($request)->all(),
            'low-stock' => $this->lowStockRows($request)->all(),
            'inventory-by-warehouse' => $this->inventoryByWarehouseRows($request)->all(),
            'loading-report' => $this->loadingReportRows($request)->all(),
            'trip-returns' => $this->tripReturnRows($request)->all(),
            default => abort(404, 'Unknown report export.'),
        };

        $filename = $type.'-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Excel-friendly opening (Urdu/PK names).
            fwrite($out, "\xEF\xBB\xBF");
            if (! empty($rows)) {
                fputcsv($out, array_keys((array) $rows[0]));
                foreach ($rows as $row) {
                    $row = (array) $row;
                    fputcsv($out, array_map(fn ($v) => is_scalar($v) || $v === null ? $v : json_encode($v), $row));
                }
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private function filteredInvoices(Request $request)
    {
        return SalesInvoice::query()
            ->where('sales_invoices.status', 'confirmed')
            ->when($request->filled('from'), fn ($q) => $q->whereDate('sales_invoices.invoice_date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('sales_invoices.invoice_date', '<=', $request->query('to')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('sales_invoices.customer_id', $request->integer('customer_id')))
            ->when($request->filled('salesman_id'), fn ($q) => $q->where('sales_invoices.salesman_id', $request->integer('salesman_id')))
            ->when($request->filled('trip_id'), fn ($q) => $q->where('sales_invoices.trip_id', $request->integer('trip_id')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('sales_invoices.warehouse_id', $request->integer('warehouse_id')));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function salesBreakdownRows(Request $request, ?string $dimension = null): Collection
    {
        $dimension = $dimension ?? (string) $request->query('dimension', 'product');

        return match ($dimension) {
            'day', 'week', 'month' => $this->salesByPeriod($request, $dimension),
            'customer' => $this->salesByCustomer($request),
            'distributor' => $this->salesByDistributor($request),
            'salesman' => $this->salesByEmployee($request),
            'trip' => $this->salesByTrip($request),
            'warehouse' => $this->salesByWarehouse($request),
            default => $this->salesByItemDimension($request, $dimension),
        };
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function salesByPeriod(Request $request, string $dimension): Collection
    {
        $format = match ($dimension) {
            'month' => 'Y-m',
            'week' => 'o-\WW',
            default => 'Y-m-d',
        };

        return $this->filteredInvoices($request)
            ->orderByDesc('invoice_date')
            ->get(['invoice_date', 'total', 'discount', 'paid_amount', 'balance'])
            ->groupBy(fn (SalesInvoice $invoice) => $invoice->invoice_date?->format($format) ?? '—')
            ->map(fn (Collection $group, string $label) => [
                'label' => $label,
                'invoice_count' => $group->count(),
                'quantity' => 0.0,
                'revenue' => round((float) $group->sum('total'), 2),
                'discount' => round((float) $group->sum('discount'), 2),
                'paid' => round((float) $group->sum('paid_amount'), 2),
                'balance' => round((float) $group->sum('balance'), 2),
                'cogs' => null,
            ])
            ->sortKeysDesc()
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function salesByCustomer(Request $request): Collection
    {
        return $this->filteredInvoices($request)
            ->join('customers', 'customers.id', '=', 'sales_invoices.customer_id')
            ->selectRaw('customers.id as group_id, customers.name as label, COUNT(*) as invoice_count, 0 as quantity, COALESCE(SUM(sales_invoices.total),0) as revenue, COALESCE(SUM(sales_invoices.discount),0) as discount, COALESCE(SUM(sales_invoices.balance),0) as balance, NULL as cogs')
            ->groupBy('customers.id', 'customers.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => $this->castBreakdownRow($row));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function salesByDistributor(Request $request): Collection
    {
        return $this->filteredInvoices($request)
            ->join('customers', 'customers.id', '=', 'sales_invoices.customer_id')
            ->selectRaw("CASE WHEN customers.is_distributor THEN 'Distributor' ELSE 'Retail' END as label, COUNT(*) as invoice_count, 0 as quantity, COALESCE(SUM(sales_invoices.total),0) as revenue, COALESCE(SUM(sales_invoices.discount),0) as discount, COALESCE(SUM(sales_invoices.balance),0) as balance, NULL as cogs")
            ->groupBy('customers.is_distributor')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => $this->castBreakdownRow($row));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function salesByEmployee(Request $request): Collection
    {
        return $this->filteredInvoices($request)
            ->leftJoin('employees', 'employees.id', '=', 'sales_invoices.salesman_id')
            ->selectRaw("COALESCE(employees.name, 'Unassigned') as label, COUNT(*) as invoice_count, 0 as quantity, COALESCE(SUM(sales_invoices.total),0) as revenue, COALESCE(SUM(sales_invoices.discount),0) as discount, COALESCE(SUM(sales_invoices.balance),0) as balance, NULL as cogs")
            ->groupBy('employees.id', 'employees.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => $this->castBreakdownRow($row));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function salesByTrip(Request $request): Collection
    {
        return $this->filteredInvoices($request)
            ->leftJoin('trips', 'trips.id', '=', 'sales_invoices.trip_id')
            ->selectRaw("COALESCE(trips.trip_no, 'Unassigned') as label, COUNT(*) as invoice_count, 0 as quantity, COALESCE(SUM(sales_invoices.total),0) as revenue, COALESCE(SUM(sales_invoices.discount),0) as discount, COALESCE(SUM(sales_invoices.balance),0) as balance, NULL as cogs")
            ->groupBy('trips.id', 'trips.trip_no')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => $this->castBreakdownRow($row));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function salesByWarehouse(Request $request): Collection
    {
        return $this->filteredInvoices($request)
            ->leftJoin('warehouses', 'warehouses.id', '=', 'sales_invoices.warehouse_id')
            ->selectRaw("COALESCE(warehouses.name, 'Unassigned') as label, COUNT(*) as invoice_count, 0 as quantity, COALESCE(SUM(sales_invoices.total),0) as revenue, COALESCE(SUM(sales_invoices.discount),0) as discount, COALESCE(SUM(sales_invoices.balance),0) as balance, NULL as cogs")
            ->groupBy('warehouses.id', 'warehouses.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => $this->castBreakdownRow($row));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function salesByItemDimension(Request $request, string $dimension): Collection
    {
        $query = SalesInvoiceItem::query()
            ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
            ->join('product_variants', 'product_variants.id', '=', 'sales_invoice_items.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('sales_invoices.status', 'confirmed')
            ->when($request->filled('from'), fn ($q) => $q->whereDate('sales_invoices.invoice_date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('sales_invoices.invoice_date', '<=', $request->query('to')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('sales_invoices.customer_id', $request->integer('customer_id')))
            ->when($request->filled('salesman_id'), fn ($q) => $q->where('sales_invoices.salesman_id', $request->integer('salesman_id')))
            ->when($request->filled('trip_id'), fn ($q) => $q->where('sales_invoices.trip_id', $request->integer('trip_id')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('sales_invoices.warehouse_id', $request->integer('warehouse_id')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('products.id', $request->integer('product_id')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('categories.id', $request->integer('category_id')))
            ->when($request->filled('variant_id'), fn ($q) => $q->where('product_variants.id', $request->integer('variant_id')));

        $metric = 'COUNT(DISTINCT sales_invoices.id) as invoice_count, COALESCE(SUM(sales_invoice_items.quantity),0) as quantity, COALESCE(SUM(sales_invoice_items.line_total),0) as revenue, COALESCE(SUM(sales_invoice_items.discount),0) as discount, COALESCE(SUM(sales_invoice_items.quantity * sales_invoice_items.cost_snapshot),0) as cogs';

        if ($dimension === 'category') {
            $query->selectRaw("categories.id as group_id, COALESCE(categories.name, 'Uncategorised') as label, {$metric}")
                ->groupBy('categories.id', 'categories.name');
        } elseif ($dimension === 'variant') {
            $query->selectRaw("product_variants.id as group_id, products.name || ' / ' || product_variants.name as label, {$metric}")
                ->groupBy('product_variants.id', 'product_variants.name', 'products.name');
        } else {
            $query->selectRaw("products.id as group_id, products.name as label, {$metric}")
                ->groupBy('products.id', 'products.name');
        }

        return $query->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => $this->castBreakdownRow($row, true));
    }

    /**
     * @return array<string, mixed>
     */
    private function castBreakdownRow(object $row, bool $withCogs = false): array
    {
        $revenue = round((float) $row->revenue, 2);
        $cogs = $withCogs ? round((float) $row->cogs, 2) : null;

        return [
            'label' => $row->label,
            'invoice_count' => (int) $row->invoice_count,
            'quantity' => round((float) $row->quantity, 3),
            'revenue' => $revenue,
            'discount' => round((float) $row->discount, 2),
            'paid' => round((float) ($row->paid ?? 0), 2),
            'balance' => round((float) ($row->balance ?? 0), 2),
            'cogs' => $cogs,
            'gross_profit' => $cogs === null ? null : round($revenue - $cogs, 2),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function discountRows(Request $request): Collection
    {
        return $this->filteredInvoices($request)
            ->where('discount', '>', 0)
            ->with('customer:id,name')
            ->orderByDesc('invoice_date')
            ->limit(1000)
            ->get()
            ->map(fn (SalesInvoice $invoice) => [
                'invoice_no' => $invoice->invoice_no,
                'invoice_date' => $invoice->invoice_date?->toDateString(),
                'customer' => $invoice->customer?->name,
                'subtotal' => round((float) $invoice->subtotal, 2),
                'discount' => round((float) $invoice->discount, 2),
                'total' => round((float) $invoice->total, 2),
            ])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function creditSalesRows(Request $request): Collection
    {
        return $this->filteredInvoices($request)
            ->where('balance', '>', 0)
            ->with('customer:id,name')
            ->orderByDesc('invoice_date')
            ->limit(1000)
            ->get()
            ->map(fn (SalesInvoice $invoice) => [
                'invoice_no' => $invoice->invoice_no,
                'invoice_date' => $invoice->invoice_date?->toDateString(),
                'customer' => $invoice->customer?->name,
                'total' => round((float) $invoice->total, 2),
                'paid_amount' => round((float) $invoice->paid_amount, 2),
                'balance' => round((float) $invoice->balance, 2),
                'payment_status' => $invoice->payment_status,
            ])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function inventoryExpiryRows(Request $request): Collection
    {
        $today = now()->startOfDay();

        return InventoryMovement::query()
            ->select([
                'stock_location_id',
                'variant_id',
                'batch_no',
                'expiry_date',
                DB::raw('SUM(quantity) as quantity'),
            ])
            ->with(['stockLocation:id,name,warehouse_id', 'variant:id,product_id,name', 'variant.product:id,name'])
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())
            ->when($request->filled('warehouse_id'), fn ($q) => $q->whereHas('stockLocation', fn ($l) => $l->where('warehouse_id', $request->integer('warehouse_id'))))
            ->when($request->filled('product_id'), fn ($q) => $q->whereHas('variant', fn ($v) => $v->where('product_id', $request->integer('product_id'))))
            ->groupBy('stock_location_id', 'variant_id', 'batch_no', 'expiry_date')
            ->havingRaw('SUM(quantity) > 0')
            ->orderBy('expiry_date')
            ->limit(1000)
            ->get()
            ->map(function ($row) use ($today) {
                $expiry = Carbon::parse($row->expiry_date)->startOfDay();
                $expired = $expiry->lt($today);

                return [
                    'location' => $row->stockLocation?->name,
                    'product' => $row->variant?->product?->name,
                    'variant' => $row->variant?->name,
                    'batch_no' => $row->batch_no,
                    'expiry_date' => $expiry->toDateString(),
                    'days_to_expiry' => (int) $today->diffInDays($expiry, false),
                    'quantity' => round((float) $row->quantity, 3),
                    'status' => $expired ? 'expired' : 'near_expiry',
                ];
            })
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function inventoryDiscrepancyRows(Request $request): Collection
    {
        return StockAdjustment::query()
            ->with(['location:id,name'])
            ->withSum('items as adjusted_quantity', 'quantity')
            ->when($request->filled('from'), fn ($q) => $q->whereDate('adjusted_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('adjusted_at', '<=', $request->query('to')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->whereHas('location', fn ($l) => $l->where('warehouse_id', $request->integer('warehouse_id'))))
            ->orderByDesc('adjusted_at')
            ->limit(1000)
            ->get()
            ->map(fn (StockAdjustment $adjustment) => [
                'reference_no' => $adjustment->reference_no,
                'adjusted_at' => $adjustment->adjusted_at?->toDateTimeString(),
                'location' => $adjustment->location?->name,
                'status' => $adjustment->status,
                'adjusted_quantity' => round((float) ($adjustment->adjusted_quantity ?? 0), 3),
                'reason' => $adjustment->reason,
            ])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function commissionRows(Request $request): Collection
    {
        return Commission::query()
            ->with(['employee:id,name,employee_no', 'invoice:id,invoice_no'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('earned_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('earned_at', '<=', $request->query('to')))
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('earned_at')
            ->limit(1000)
            ->get()
            ->map(fn (Commission $commission) => [
                'employee' => $commission->employee?->name,
                'employee_no' => $commission->employee?->employee_no,
                'invoice_no' => $commission->invoice?->invoice_no,
                'base_amount' => round((float) $commission->base_amount, 2),
                'commission_amount' => round((float) $commission->commission_amount, 2),
                'status' => $commission->status,
                'earned_at' => $commission->earned_at?->toDateString(),
                'paid_at' => $commission->paid_at?->toDateString(),
            ])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function tripProfitabilityRows(Request $request): Collection
    {
        return Trip::query()
            ->with(['warehouse:id,name', 'vehicle:id,name', 'settlement', 'salesmen.employee:id,name,employee_no'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('trip_date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('trip_date', '<=', $request->query('to')))
            ->when($request->filled('trip_id'), fn ($q) => $q->where('id', $request->integer('trip_id')))
            ->when($request->filled('vehicle_id'), fn ($q) => $q->where('vehicle_id', $request->integer('vehicle_id')))
            ->when($request->filled('salesman_id'), fn ($q) => $q->whereHas('salesmen', fn ($s) => $s->where('employee_id', $request->integer('salesman_id'))))
            ->orderByDesc('trip_date')
            ->limit(1000)
            ->get()
            ->map(function (Trip $trip) {
                $invoices = SalesInvoice::query()->where('trip_id', $trip->id)->where('status', 'confirmed');
                $sales = (float) (clone $invoices)->sum('total');
                $collected = (float) (clone $invoices)->sum('paid_amount');

                $cogs = (float) SalesInvoiceItem::query()
                    ->whereHas('invoice', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'confirmed'))
                    ->sum(DB::raw('quantity * cost_snapshot'));

                $expenses = (float) TripExpense::query()->where('trip_id', $trip->id)->sum('amount');
                $fuel = (float) TripExpense::query()->where('trip_id', $trip->id)->whereRaw('LOWER(category) LIKE ?', ['%fuel%'])->sum('amount');
                $settlement = $trip->settlement;
                $salesmen = $trip->salesmen->map(fn ($s) => $s->employee?->name)->filter()->values();

                return [
                    'trip_no' => $trip->trip_no,
                    'trip_date' => $trip->trip_date?->toDateString(),
                    'status' => $trip->status,
                    'warehouse' => $trip->warehouse?->name,
                    'vehicle' => $trip->vehicle?->name,
                    'salesmen' => $salesmen->implode(', '),
                    'sales_total' => round($sales, 2),
                    'collected_amount' => round($collected, 2),
                    'cogs' => round($cogs, 2),
                    'expenses_total' => round($expenses, 2),
                    'fuel_expenses' => round($fuel, 2),
                    'gross_profit' => round($sales - $cogs - $expenses, 2),
                    'settlement_status' => $settlement?->status,
                    'sellable_returned' => $settlement ? round((float) $settlement->sellable_returned, 3) : null,
                    'damaged_returned' => $settlement ? round((float) $settlement->damaged_returned, 3) : null,
                    'expired_returned' => $settlement ? round((float) $settlement->expired_returned, 3) : null,
                ];
            })
            ->values();
    }

    /**
     * @return array{total: float, customers: Collection<int, array<string, mixed>>}
     */
    public function lowStock(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->lowStockRows($request)->all();

        return response()->json([
            'summary' => [
                'count' => count($rows),
                'out_of_stock' => collect($rows)->where('quantity_on_hand', '<=', 0)->count(),
                'low_stock' => collect($rows)->where('quantity_on_hand', '>', 0)->count(),
            ],
            'filters' => [
                'warehouse_id' => $request->query('warehouse_id'),
                'product_id' => $request->query('product_id'),
            ],
            'data' => $rows,
        ]);
    }

    public function loadingReport(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->loadingReportRows($request)->all();

        return response()->json([
            'summary' => [
                'count' => count($rows),
                'total_quantity' => round((float) collect($rows)->sum('quantity'), 3),
                'total_value' => round((float) collect($rows)->sum('line_value'), 2),
            ],
            'filters' => [
                'from' => $request->query('from'),
                'to' => $request->query('to'),
                'trip_id' => $request->query('trip_id'),
                'warehouse_id' => $request->query('warehouse_id'),
            ],
            'data' => $rows,
        ]);
    }

    public function tripReturns(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');

        $rows = $this->tripReturnRows($request)->all();

        return response()->json([
            'summary' => [
                'count' => count($rows),
                'loaded_qty' => round((float) collect($rows)->sum('loaded_qty'), 3),
                'sold_qty' => round((float) collect($rows)->sum('sold_qty'), 3),
                'returned_qty' => round((float) collect($rows)->sum('sellable_returned_qty'), 3),
                'damaged_qty' => round((float) collect($rows)->sum('damaged_returned_qty'), 3),
                'expired_qty' => round((float) collect($rows)->sum('expired_returned_qty'), 3),
                'missing_qty' => round((float) collect($rows)->sum('missing_qty'), 3),
            ],
            'filters' => [
                'from' => $request->query('from'),
                'to' => $request->query('to'),
                'trip_id' => $request->query('trip_id'),
            ],
            'data' => $rows,
        ]);
    }

    private function salesReturnRows(Request $request): Collection
    {
        return SalesReturn::query()
            ->with(['customer:id,name', 'invoice:id,invoice_no'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('returned_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('returned_at', '<=', $request->query('to')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('returned_at')
            ->orderByDesc('id')
            ->limit(1000)
            ->get()
            ->map(fn (SalesReturn $r) => [
                'id' => $r->id,
                'return_no' => $r->return_no,
                'returned_at' => $r->returned_at?->toDateString(),
                'customer' => $r->customer?->name,
                'invoice_no' => $r->invoice?->invoice_no,
                'status' => $r->status,
                'total' => (float) $r->total,
                'reason' => $r->reason,
            ]);
    }

    private function stockMovementRows(Request $request): Collection
    {
        return InventoryMovement::query()
            ->with(['variant.product:id,name,category_id', 'variant.product.category:id,name', 'stockLocation.warehouse:id,name'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('occurred_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('occurred_at', '<=', $request->query('to')))
            ->when($request->filled('movement_type'), fn ($q) => $q->where('movement_type', $request->query('movement_type')))
            ->when($request->filled('product_id'), function ($q) use ($request) {
                $q->whereHas('variant', fn ($v) => $v->where('product_id', $request->integer('product_id')));
            })
            ->when($request->filled('warehouse_id'), function ($q) use ($request) {
                $q->whereHas('stockLocation', fn ($l) => $l->where('warehouse_id', $request->integer('warehouse_id')));
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(2000)
            ->get()
            ->map(function (InventoryMovement $m) {
                $product = $m->variant?->product;
                $location = $m->stockLocation;
                return [
                    'id' => $m->id,
                    'occurred_at' => $m->occurred_at?->toDateTimeString(),
                    'movement_type' => $m->movement_type,
                    'reference_type' => $m->reference_type,
                    'reference_id' => $m->reference_id,
                    'product' => $product?->name,
                    'variant' => $m->variant?->variant_name ?? $m->variant?->sku,
                    'warehouse' => $location?->warehouse?->name,
                    'location' => $location?->name,
                    'quantity' => (float) $m->quantity,
                    'unit_cost' => (float) $m->unit_cost,
                    'batch_no' => $m->batch_no,
                    'expiry_date' => $m->expiry_date?->toDateString(),
                    'reason' => $m->reason,
                ];
            });
    }

    private function settlementHistoryRows(Request $request): Collection
    {
        return TripSettlement::query()
            ->with(['trip:id,trip_no,status,trip_date'])
            ->when($request->filled('trip_id'), fn ($q) => $q->where('trip_id', $request->integer('trip_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('from'), fn ($q) => $q->whereHas('trip', fn ($t) => $t->whereDate('trip_date', '>=', $request->query('from'))))
            ->when($request->filled('to'), fn ($q) => $q->whereHas('trip', fn ($t) => $t->whereDate('trip_date', '<=', $request->query('to'))))
            ->orderByDesc('id')
            ->limit(1000)
            ->get()
            ->map(fn (TripSettlement $s) => [
                'id' => $s->id,
                'trip_no' => $s->trip?->trip_no,
                'trip_status' => $s->trip?->status,
                'trip_date' => $s->trip?->trip_date?->toDateString(),
                'settlement_status' => $s->status,
                'cash_collected' => (float) $s->cash_collected,
                'credit_sales' => (float) $s->credit_sales,
                'sellable_returned' => (float) $s->sellable_returned,
                'damaged_returned' => (float) $s->damaged_returned,
                'expired_returned' => (float) $s->expired_returned,
                'expenses_total' => (float) $s->expenses_total,
                'variance' => (float) $s->variance,
                'settled_at' => $s->settled_at?->toDateTimeString(),
            ]);
    }

    private function inventoryByWarehouseRows(Request $request): Collection
    {
        return InventoryBalance::query()
            ->with(['stockLocation.warehouse:id,name', 'variant:id,product_id,name,sku,stock_unit_id', 'variant.product:id,name,category_id', 'variant.product.category:id,name', 'variant.stockUnit:id,name,symbol'])
            ->when($request->filled('product_id'), fn ($q) => $q->whereHas('variant', fn ($v) => $v->where('product_id', $request->integer('product_id'))))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->whereHas('stockLocation', fn ($l) => $l->where('warehouse_id', $request->integer('warehouse_id'))))
            ->get()
            ->groupBy(fn (InventoryBalance $b) => ($b->stockLocation?->warehouse_id ?? 0).':'.($b->variant_id ?? 0))
            ->map(function (Collection $rows) {
                $first = $rows->first();
                $qty = round((float) $rows->sum('quantity'), 3);
                $value = round((float) $rows->sum(fn ($r) => (float) $r->quantity * (float) $r->average_cost), 2);
                return [
                    'warehouse' => $first?->stockLocation?->warehouse?->name,
                    'product' => $first?->variant?->product?->name,
                    'category' => $first?->variant?->product?->category?->name,
                    'variant' => $first?->variant?->name ?? $first?->variant?->sku,
                    'sku' => $first?->variant?->sku,
                    'quantity_on_hand' => $qty,
                    'unit' => $first?->variant?->stockUnit?->symbol,
                    'stock_value' => $value,
                ];
            })
            ->filter(fn ($row) => abs((float) $row['quantity_on_hand']) > 0 || (float) $row['stock_value'] != 0.0)
            ->sortBy(fn ($row) => [$row['warehouse'] ?? '', $row['product'] ?? '', $row['variant'] ?? ''])
            ->values();
    }

    private function lowStockRows(Request $request): Collection
    {
        return InventoryBalance::query()
            ->with(['stockLocation.warehouse:id,name', 'variant:id,product_id,name,sku,reorder_level,stock_unit_id', 'variant.product:id,name,category_id', 'variant.product.category:id,name', 'variant.stockUnit:id,name,symbol'])
            ->whereHas('variant', fn ($q) => $q->whereNotNull('reorder_level'))
            ->when($request->filled('product_id'), fn ($q) => $q->whereHas('variant', fn ($v) => $v->where('product_id', $request->integer('product_id'))))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->whereHas('stockLocation', fn ($l) => $l->where('warehouse_id', $request->integer('warehouse_id'))))
            ->get()
            ->filter(function (InventoryBalance $balance) {
                $level = (float) ($balance->variant?->reorder_level ?? 0);
                return $level > 0 && (float) $balance->quantity <= $level;
            })
            ->sortBy(fn (InventoryBalance $b) => [(float) $b->quantity, $b->variant?->product?->name ?? ''])
            ->values()
            ->map(function (InventoryBalance $balance) {
                $qty = round((float) $balance->quantity, 3);
                $level = round((float) ($balance->variant?->reorder_level ?? 0), 3);
                return [
                    'product' => $balance->variant?->product?->name,
                    'category' => $balance->variant?->product?->category?->name,
                    'variant' => $balance->variant?->name ?? $balance->variant?->sku,
                    'sku' => $balance->variant?->sku,
                    'warehouse' => $balance->stockLocation?->warehouse?->name,
                    'location' => $balance->stockLocation?->name,
                    'quantity_on_hand' => $qty,
                    'reorder_level' => $level,
                    'shortage' => round(max($level - $qty, 0), 3),
                    'unit' => $balance->variant?->stockUnit?->symbol,
                    'status' => $qty <= 0 ? 'out_of_stock' : 'low_stock',
                ];
            });
    }

    private function loadingReportRows(Request $request): Collection
    {
        return LoadingSheet::query()
            ->with(['trip:id,trip_no,trip_date,warehouse_id', 'trip.warehouse:id,name', 'items.variant:id,product_id,name,sku', 'items.variant.product:id,name'])
            ->when($request->filled('trip_id'), fn ($q) => $q->where('trip_id', $request->integer('trip_id')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereHas('trip', fn ($t) => $t->whereDate('trip_date', '>=', $request->query('from'))))
            ->when($request->filled('to'), fn ($q) => $q->whereHas('trip', fn ($t) => $t->whereDate('trip_date', '<=', $request->query('to'))))
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->flatMap(function (LoadingSheet $sheet) {
                return $sheet->items->map(function ($item) use ($sheet) {
                    $qty = (float) $item->quantity;
                    $cost = (float) $item->unit_cost;
                    return [
                        'loading_no' => $sheet->loading_no,
                        'status' => $sheet->status,
                        'trip_no' => $sheet->trip?->trip_no,
                        'trip_date' => $sheet->trip?->trip_date?->toDateString(),
                        'warehouse' => $sheet->trip?->warehouse?->name,
                        'product' => $item->variant?->product?->name,
                        'variant' => $item->variant?->name ?? $item->variant?->sku,
                        'batch_no' => $item->batch_no,
                        'expiry_date' => $item->expiry_date?->toDateString(),
                        'quantity' => round($qty, 3),
                        'unit_cost' => round($cost, 2),
                        'line_value' => round($qty * $cost, 2),
                    ];
                });
            })
            ->values();
    }

    private function tripReturnRows(Request $request): Collection
    {
        return TripReturnVerification::query()
            ->with(['trip:id,trip_no,trip_date,status', 'variant:id,product_id,name,sku', 'variant.product:id,name'])
            ->when($request->filled('trip_id'), fn ($q) => $q->where('trip_id', $request->integer('trip_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereHas('trip', fn ($t) => $t->whereDate('trip_date', '>=', $request->query('from'))))
            ->when($request->filled('to'), fn ($q) => $q->whereHas('trip', fn ($t) => $t->whereDate('trip_date', '<=', $request->query('to'))))
            ->orderByDesc('id')
            ->limit(1000)
            ->get()
            ->map(fn (TripReturnVerification $r) => [
                'trip_no' => $r->trip?->trip_no,
                'trip_date' => $r->trip?->trip_date?->toDateString(),
                'trip_status' => $r->trip?->status,
                'product' => $r->variant?->product?->name,
                'variant' => $r->variant?->name ?? $r->variant?->sku,
                'batch_no' => $r->batch_no,
                'loaded_qty' => (float) $r->loaded_qty,
                'sold_qty' => (float) $r->sold_qty,
                'sellable_returned_qty' => (float) $r->sellable_returned_qty,
                'damaged_returned_qty' => (float) $r->damaged_returned_qty,
                'expired_returned_qty' => (float) $r->expired_returned_qty,
                'missing_qty' => (float) $r->missing_qty,
                'verification_status' => $r->status,
            ]);
    }

    private function receivablesData(): array
    {
        $rows = Customer::query()->where('is_active', true)->orderBy('name')->get()->map(function (Customer $c) {
            $invoiced = (float) SalesInvoice::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('total');
            $returns = (float) SalesReturn::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('total');
            $payments = (float) Payment::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('amount');
            $outstanding = round((float) $c->opening_balance + $invoiced - $returns - $payments, 2);

            return [
                'customer_id' => $c->id,
                'name' => $c->name,
                'outstanding_balance' => $outstanding,
            ];
        })->values();

        return ['total' => round((float) $rows->sum('outstanding_balance'), 2), 'customers' => $rows];
    }

    /**
     * @return array{total: float, suppliers: Collection<int, array<string, mixed>>}
     */
    private function payablesData(): array
    {
        $rows = Supplier::query()->where('is_active', true)->orderBy('name')->get()->map(function (Supplier $s) {
            $purchases = (float) Purchase::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('total');
            $returns = (float) PurchaseReturn::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('total');
            $payments = (float) SupplierPayment::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('amount');
            $refunds = (float) \App\Models\SupplierRefund::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('amount');
            $outstanding = round((float) $s->opening_balance + $purchases - $returns - $payments + $refunds, 2);

            return [
                'supplier_id' => $s->id,
                'name' => $s->name,
                'outstanding_balance' => $outstanding,
            ];
        })->values();

        return ['total' => round((float) $rows->sum('outstanding_balance'), 2), 'suppliers' => $rows];
    }

    /**
     * @return array<string, float>
     */
    private function profitabilityData(): array
    {
        $items = SalesInvoiceItem::query()
            ->whereHas('invoice', fn ($q) => $q->where('status', 'confirmed'))
            ->get(['quantity', 'unit_price', 'cost_snapshot', 'discount', 'line_total']);

        $revenue = 0.0;
        $cogs = 0.0;
        foreach ($items as $item) {
            $revenue += (float) $item->line_total;
            $cogs += (float) $item->quantity * (float) $item->cost_snapshot;
        }
        $returns = (float) SalesReturn::query()->where('status', 'confirmed')->sum('total');
        $grossProfit = $revenue - $cogs - $returns;
        $expenses = (float) Expense::query()->where('status', 'paid')->sum('amount');

        return [
            'revenue' => round($revenue, 2),
            'cogs' => round($cogs, 2),
            'sales_returns' => round($returns, 2),
            'gross_profit' => round($grossProfit, 2),
            'expenses_paid' => round($expenses, 2),
            'net_profit' => round($grossProfit - $expenses, 2),
            'margin_percent' => $revenue > 0 ? round(($grossProfit / $revenue) * 100, 2) : 0.0,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function employeesData(?string $from = null, ?string $to = null)
    {
        $rows = Employee::query()->orderBy('name')->get()->map(function (Employee $employee) use ($from, $to) {
            $invoices = SalesInvoice::query()->where('status', 'confirmed')->where('salesman_id', $employee->id);
            if ($from) $invoices->whereDate('invoice_date', '>=', $from);
            if ($to) $invoices->whereDate('invoice_date', '<=', $to);
            $total = (float) (clone $invoices)->sum('total');
            $paid = (float) (clone $invoices)->sum('paid_amount');
            $count = (clone $invoices)->count();

            $commQ = Commission::query()->where('employee_id', $employee->id);
            $commPaidQ = Commission::query()->where('employee_id', $employee->id)->where('status', 'paid');
            if ($from) { $commQ->whereDate('created_at', '>=', $from); $commPaidQ->whereDate('paid_at', '>=', $from); }
            if ($to) { $commQ->whereDate('created_at', '<=', $to.' 23:59:59'); $commPaidQ->whereDate('paid_at', '<=', $to.' 23:59:59'); }
            $commissionTotal = (float) $commQ->sum('commission_amount');
            $commissionPaid = (float) $commPaidQ->sum('commission_amount');

            return [
                'employee_id' => $employee->id,
                'employee_no' => $employee->employee_no,
                'name' => $employee->name,
                'role' => $employee->role,
                'invoice_count' => $count,
                'sales_total' => round($total, 2),
                'collected_amount' => round($paid, 2),
                'outstanding_amount' => round($total - $paid, 2),
                'commission_earned' => round($commissionTotal, 2),
                'commission_paid' => round($commissionPaid, 2),
                'commission_pending' => round($commissionTotal - $commissionPaid, 2),
            ];
        });

        return $rows->sortByDesc('sales_total')->values()->map(fn (array $row, int $index) => [
            'sales_rank' => $index + 1,
            ...$row,
        ])->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function employeeAdvancesData(Request $request): Collection
    {
        $query = EmployeeAdvance::query()
            ->with('employee:id,name,employee_no')
            ->orderByDesc('advance_date')
            ->orderByDesc('id');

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

        return $query->get()->map(fn (EmployeeAdvance $advance) => [
            'advance_no' => $advance->advance_no,
            'employee_no' => $advance->employee?->employee_no,
            'employee' => $advance->employee?->name,
            'advance_date' => $advance->advance_date?->toDateString(),
            'amount' => round((float) $advance->amount, 2),
            'recovered_amount' => round((float) $advance->recovered_amount, 2),
            'balance' => round((float) $advance->balance, 2),
            'status' => $advance->status,
            'reference' => $advance->reference,
        ])->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function tripsData(?Request $request = null)
    {
        $q = Trip::query()->with(['warehouse', 'vehicle', 'settlement']);
        if ($request) {
            if ($request->filled('from')) $q->whereDate('trip_date', '>=', $request->query('from'));
            if ($request->filled('to')) $q->whereDate('trip_date', '<=', $request->query('to'));
            if ($request->filled('trip_id')) $q->where('id', $request->integer('trip_id'));
            if ($request->filled('vehicle_id')) $q->where('vehicle_id', $request->integer('vehicle_id'));
        }
        return $q->latest('id')->get()->map(function (Trip $trip) {
            $loadedQty = (float) LoadingSheetItem::query()
                ->whereHas('loadingSheet', fn ($q) => $q->where('trip_id', $trip->id)->where('status', 'approved'))
                ->sum('quantity');

            $sales = SalesInvoice::query()->where('status', 'confirmed')->where('trip_id', $trip->id);
            $salesTotal = (float) (clone $sales)->sum('total');
            $salesPaid = (float) (clone $sales)->sum('paid_amount');
            $expenses = (float) TripExpense::query()->where('trip_id', $trip->id)->sum('amount');
            $settlement = $trip->settlement;

            return [
                'trip_id' => $trip->id,
                'trip_no' => $trip->trip_no,
                'trip_date' => $trip->trip_date?->toDateString(),
                'status' => $trip->status,
                'warehouse' => $trip->warehouse?->name,
                'vehicle' => $trip->vehicle?->name,
                'loaded_quantity' => round($loadedQty, 3),
                'sales_total' => round($salesTotal, 2),
                'collected_amount' => round($salesPaid, 2),
                'expenses_total' => round($expenses, 2),
                'settlement_status' => $settlement?->status,
                'settlement_variance' => $settlement ? round((float) $settlement->variance, 2) : null,
            ];
        })->values();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function salesExportRows(Request $request): array
    {
        return $this->filteredInvoices($request)->with('customer')->latest('id')->get()->map(fn (SalesInvoice $i) => [
            'invoice_no' => $i->invoice_no,
            'date' => $i->invoice_date?->toDateString(),
            'customer' => $i->customer?->name,
            'total' => $i->total,
            'paid_amount' => $i->paid_amount,
            'balance' => $i->balance,
            'payment_status' => $i->payment_status,
            'status' => $i->status,
        ])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function inventoryExportRows(): array
    {
        return InventoryBalance::query()->with(['stockLocation', 'variant.product'])->get()->map(fn (InventoryBalance $b) => [
            'location' => $b->stockLocation?->name,
            'product' => $b->variant?->product?->name,
            'variant' => $b->variant?->name,
            'quantity' => $b->quantity,
            'average_cost' => $b->average_cost,
            'value' => round((float) $b->quantity * (float) $b->average_cost, 2),
        ])->all();
    }

    public function customerStatement(Customer $customer): JsonResponse
    {
        Gate::authorize('reports.view');
        $invoices = SalesInvoice::query()->where('customer_id', $customer->id)->orderBy('invoice_date')->get(['id', 'invoice_no', 'invoice_date', 'total', 'paid_amount', 'balance', 'status', 'payment_status']);
        $returns = SalesReturn::query()->where('customer_id', $customer->id)->orderBy('returned_at')->get(['id', 'return_no', 'returned_at', 'total', 'status']);
        $payments = Payment::query()->where('customer_id', $customer->id)->orderBy('received_at')->get(['id', 'payment_no', 'received_at', 'amount', 'status', 'reference', 'invoice_id']);
        $invoiced = (float) $invoices->where('status', 'confirmed')->sum('total');
        $returned = (float) $returns->where('status', 'confirmed')->sum('total');
        $paid = (float) $payments->where('status', 'confirmed')->sum('amount');
        $opening = (float) $customer->opening_balance;
        $closing = round($opening + $invoiced - $returned - $paid, 2);

        return response()->json(['data' => [
            'customer' => ['id' => $customer->id, 'name' => $customer->name],
            'opening_balance' => round($opening, 2),
            'invoiced' => round($invoiced, 2),
            'returns' => round($returned, 2),
            'payments' => round($paid, 2),
            'closing_balance' => $closing,
            'invoices' => $invoices,
            'sales_returns' => $returns,
            'payments_list' => $payments,
        ]]);
    }

    public function supplierStatement(Supplier $supplier): JsonResponse
    {
        Gate::authorize('reports.view');
        $purchases = Purchase::query()->where('supplier_id', $supplier->id)->orderBy('purchase_date')->get(['id', 'reference_no', 'purchase_date', 'total', 'status', 'payment_status']);
        $returns = PurchaseReturn::query()->where('supplier_id', $supplier->id)->orderBy('returned_at')->get(['id', 'return_no', 'returned_at', 'total', 'status']);
        $payments = SupplierPayment::query()->where('supplier_id', $supplier->id)->orderBy('paid_at')->get(['id', 'payment_no', 'paid_at', 'amount', 'status', 'reference']);
        $refunds = \App\Models\SupplierRefund::query()->where('supplier_id', $supplier->id)->orderBy('received_at')->get(['id', 'refund_no', 'received_at', 'amount', 'status', 'reference']);
        $purchased = (float) $purchases->where('status', 'confirmed')->sum('total');
        $returned = (float) $returns->where('status', 'confirmed')->sum('total');
        $paid = (float) $payments->where('status', 'confirmed')->sum('amount');
        $refunded = (float) $refunds->where('status', 'confirmed')->sum('amount');
        $opening = (float) $supplier->opening_balance;
        $closing = round($opening + $purchased - $returned - $paid + $refunded, 2);

        return response()->json(['data' => [
            'supplier' => ['id' => $supplier->id, 'name' => $supplier->name],
            'opening_balance' => round($opening, 2),
            'purchases' => round($purchased, 2),
            'returns' => round($returned, 2),
            'payments' => round($paid, 2),
            'refunds_received' => round($refunded, 2),
            'closing_balance' => $closing,
            'purchase_list' => $purchases,
            'purchase_returns' => $returns,
            'payments_list' => $payments,
            'refunds_list' => $refunds,
        ]]);
    }

    public function trialBalance(): JsonResponse
    {
        Gate::authorize('accounting.view');
        $rows = Account::query()->orderBy('code')->get()->map(function (Account $account) {
            $debit = (float) JournalLine::query()->where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->where('status', 'posted'))->sum('debit');
            $credit = (float) JournalLine::query()->where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->where('status', 'posted'))->sum('credit');

            return ['account_id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type, 'debit' => round($debit, 2), 'credit' => round($credit, 2), 'balance' => round($debit - $credit, 2)];
        })->values();

        return response()->json(['data' => ['rows' => $rows, 'total_debit' => round((float) $rows->sum('debit'), 2), 'total_credit' => round((float) $rows->sum('credit'), 2)]]);
    }

    public function profitLoss(): JsonResponse
    {
        Gate::authorize('accounting.view');
        $rows = Account::query()->whereIn('type', ['income', 'expense'])->orderBy('code')->get()->map(function (Account $account) {
            $debit = (float) JournalLine::query()->where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->where('status', 'posted'))->sum('debit');
            $credit = (float) JournalLine::query()->where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->where('status', 'posted'))->sum('credit');
            $amount = $account->type === 'income' ? round($credit - $debit, 2) : round($debit - $credit, 2);

            return ['account_id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type, 'amount' => $amount];
        })->values();
        $income = round((float) $rows->where('type', 'income')->sum('amount'), 2);
        $expense = round((float) $rows->where('type', 'expense')->sum('amount'), 2);

        return response()->json(['data' => ['income' => $income, 'expenses' => $expense, 'net_profit' => round($income - $expense, 2), 'rows' => $rows]]);
    }

    public function balanceSheet(): JsonResponse
    {
        Gate::authorize('accounting.view');
        $rows = Account::query()->whereIn('type', ['asset', 'liability', 'equity'])->orderBy('code')->get()->map(function (Account $account) {
            $debit = (float) JournalLine::query()->where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->where('status', 'posted'))->sum('debit');
            $credit = (float) JournalLine::query()->where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->where('status', 'posted'))->sum('credit');
            $balance = in_array($account->type, ['asset'], true) ? round($debit - $credit, 2) : round($credit - $debit, 2);

            return ['account_id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type, 'balance' => $balance];
        })->values();

        return response()->json(['data' => [
            'assets' => round((float) $rows->where('type', 'asset')->sum('balance'), 2),
            'liabilities' => round((float) $rows->where('type', 'liability')->sum('balance'), 2),
            'equity' => round((float) $rows->where('type', 'equity')->sum('balance'), 2),
            'rows' => $rows,
        ]]);
    }

    public function cashBank(): JsonResponse
    {
        Gate::authorize('accounting.view');
        $cash = CashAccount::query()->with('account')->get()->map(function ($a) {
            $posted = $a->account_id ? (float) JournalLine::query()->where('account_id', $a->account_id)->whereHas('entry', fn ($q) => $q->where('status', 'posted'))->selectRaw('COALESCE(SUM(debit-credit),0) as net')->value('net') : 0.0;

            return ['type' => 'cash', 'id' => $a->id, 'name' => $a->name, 'opening_balance' => round((float) $a->opening_balance, 2), 'posted_net' => round($posted, 2), 'balance' => round((float) $a->opening_balance + $posted, 2)];
        });
        $bank = BankAccount::query()->with('account')->get()->map(function ($a) {
            $posted = $a->account_id ? (float) JournalLine::query()->where('account_id', $a->account_id)->whereHas('entry', fn ($q) => $q->where('status', 'posted'))->selectRaw('COALESCE(SUM(debit-credit),0) as net')->value('net') : 0.0;

            return ['type' => 'bank', 'id' => $a->id, 'name' => $a->name, 'bank_name' => $a->bank_name, 'opening_balance' => round((float) $a->opening_balance, 2), 'posted_net' => round($posted, 2), 'balance' => round((float) $a->opening_balance + $posted, 2)];
        });
        $rows = $cash->concat($bank)->values();

        return response()->json(['data' => ['total' => round((float) $rows->sum('balance'), 2), 'accounts' => $rows]]);
    }

    public function receivablesDrilldown(): JsonResponse
    {
        Gate::authorize('reports.view');
        $rows = Customer::query()->orderBy('name')->get()->map(function (Customer $c) {
            $invoiced = (float) SalesInvoice::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('total');
            $returns = (float) SalesReturn::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('total');
            $payments = (float) Payment::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('amount');
            $outstanding = round((float) $c->opening_balance + $invoiced - $returns - $payments, 2);

            return ['customer_id' => $c->id, 'name' => $c->name, 'opening_balance' => round((float) $c->opening_balance, 2), 'invoiced' => round($invoiced, 2), 'returns' => round($returns, 2), 'payments' => round($payments, 2), 'outstanding' => $outstanding];
        })->values();

        return response()->json(['data' => ['total' => round((float) $rows->sum('outstanding'), 2), 'rows' => $rows]]);
    }

    public function payablesDrilldown(): JsonResponse
    {
        Gate::authorize('reports.view');
        $rows = Supplier::query()->orderBy('name')->get()->map(function (Supplier $s) {
            $purchases = (float) Purchase::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('total');
            $returns = (float) PurchaseReturn::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('total');
            $payments = (float) SupplierPayment::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('amount');
            $outstanding = round((float) $s->opening_balance + $purchases - $returns - $payments, 2);

            return ['supplier_id' => $s->id, 'name' => $s->name, 'opening_balance' => round((float) $s->opening_balance, 2), 'purchases' => round($purchases, 2), 'returns' => round($returns, 2), 'payments' => round($payments, 2), 'outstanding' => $outstanding];
        })->values();

        return response()->json(['data' => ['total' => round((float) $rows->sum('outstanding'), 2), 'rows' => $rows]]);
    }

    private function receivablesTotal(): float
    {
        $customers = Customer::query()->get();
        $total = 0.0;
        foreach ($customers as $c) {
            $invoiced = (float) SalesInvoice::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('total');
            $returns = (float) SalesReturn::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('total');
            $payments = (float) Payment::query()->where('customer_id', $c->id)->where('status', 'confirmed')->sum('amount');
            $total += (float) $c->opening_balance + $invoiced - $returns - $payments;
        }

        return $total;
    }

    private function payablesTotal(): float
    {
        $suppliers = Supplier::query()->get();
        $total = 0.0;
        foreach ($suppliers as $s) {
            $purchases = (float) Purchase::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('total');
            $returns = (float) PurchaseReturn::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('total');
            $payments = (float) SupplierPayment::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('amount');
            $refunds = (float) \App\Models\SupplierRefund::query()->where('supplier_id', $s->id)->where('status', 'confirmed')->sum('amount');
            $total += (float) $s->opening_balance + $purchases - $returns - $payments + $refunds;
        }

        return $total;
    }


    public function generalLedger(Request $request): JsonResponse
    {
        Gate::authorize('accounting.view');
        $rows = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journal_entries.status', 'posted')
            ->when($request->filled('from'), fn ($qq) => $qq->whereDate('journal_entries.entry_date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($qq) => $qq->whereDate('journal_entries.entry_date', '<=', $request->query('to')))
            ->when($request->filled('account_id'), fn ($qq) => $qq->where('journal_lines.account_id', $request->integer('account_id')))
            ->orderBy('journal_entries.entry_date')->orderBy('journal_lines.id')
            ->select([
                'journal_lines.id','journal_entries.entry_date','journal_entries.entry_no as entry_no','journal_entries.memo','journal_entries.reference_type','journal_entries.reference_id',
                'accounts.code as account_code','accounts.name as account_name','journal_lines.debit','journal_lines.credit','journal_lines.description as line_description',
            ])->limit(1000)->get();
        return response()->json(['data' => $rows, 'meta' => ['count' => $rows->count(), 'limit' => 1000]]);
    }

    public function cashbook(Request $request): JsonResponse { return $this->accountBook($request, 'cash'); }
    public function bankbook(Request $request): JsonResponse { return $this->accountBook($request, 'bank'); }

    private function accountBook(Request $request, string $type): JsonResponse
    {
        Gate::authorize('accounting.view');
        $accountIds = Account::query()->where('is_active', true)->where('type', $type)->pluck('id');
        $rows = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journal_entries.status', 'posted')
            ->whereIn('journal_lines.account_id', $accountIds)
            ->when($request->filled('from'), fn ($qq) => $qq->whereDate('journal_entries.entry_date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($qq) => $qq->whereDate('journal_entries.entry_date', '<=', $request->query('to')))
            ->when($request->filled('account_id'), fn ($qq) => $qq->where('journal_lines.account_id', $request->integer('account_id')))
            ->orderBy('journal_entries.entry_date')->orderBy('journal_lines.id')
            ->select([
                'journal_lines.id','journal_entries.entry_date','journal_entries.entry_no as entry_no','journal_entries.memo',
                'accounts.code as account_code','accounts.name as account_name','journal_lines.debit','journal_lines.credit','journal_lines.description as line_description',
            ])->limit(1000)->get();
        $totalDebit = round((float) $rows->sum('debit'), 2);
        $totalCredit = round((float) $rows->sum('credit'), 2);
        return response()->json(['data' => $rows, 'meta' => ['total_debit' => $totalDebit, 'total_credit' => $totalCredit, 'net' => round($totalDebit - $totalCredit, 2), 'type' => $type, 'count' => $rows->count(), 'limit' => 1000]]);
    }
    private function cashBankTotal(): float
    {
        $accountIds = CashAccount::query()->pluck('account_id')
            ->merge(BankAccount::query()->pluck('account_id'))
            ->filter()
            ->unique()
            ->values();

        $opening = (float) CashAccount::query()->sum('opening_balance') + (float) BankAccount::query()->sum('opening_balance');

        if ($accountIds->isEmpty()) {
            return $opening;
        }

        $posted = (float) JournalLine::query()
            ->whereIn('account_id', $accountIds)
            ->whereHas('entry', fn ($q) => $q->where('status', 'posted'))
            ->selectRaw('COALESCE(SUM(debit - credit),0) as net')
            ->value('net');

        return $opening + $posted;
    }
}
