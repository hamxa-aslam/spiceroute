<!doctype html>
<html><head><meta charset="utf-8"><title>Trip Settlement {{ $trip->trip_no }}</title>
<style>
body{font-family:Arial,sans-serif;color:#222;margin:24px;font-size:12px}
.header{display:flex;justify-content:space-between;border-bottom:2px solid #b45309;padding-bottom:12px;margin-bottom:16px}
.brand{font-size:22px;font-weight:700;color:#b45309}
.muted{color:#666}
table{width:100%;border-collapse:collapse;margin-top:12px}
th,td{border:1px solid #ddd;padding:6px 8px;text-align:left}
th{background:#fff7ed}
.right{text-align:right}
.grid{display:flex;gap:24px;margin-bottom:12px}
.card{flex:1}
.totals{width:340px;margin-left:auto;margin-top:12px}
.totals td{border:none;padding:4px 0}
.badge{display:inline-block;padding:2px 8px;border-radius:10px;background:#eee;font-size:11px}
@media print{.no-print{display:none} body{margin:0}}
</style></head><body>
<div class="no-print" style="margin-bottom:12px"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="header">
  <div><div class="brand">SpiceRoute</div><div class="muted">Wholesale Distribution</div></div>
  <div style="text-align:right"><div style="font-size:18px;font-weight:700">Trip Settlement Statement</div><div>{{ $trip->trip_no }}</div><div class="muted">{{ optional($trip->trip_date)->format('Y-m-d') }}</div></div>
</div>
<div class="grid">
  <div class="card"><strong>Trip</strong>
    <div>Status: <span class="badge">{{ $trip->status }}</span></div>
    <div>Warehouse: {{ $trip->warehouse?->name ?? '-' }}</div>
    <div>Vehicle: {{ $trip->vehicle?->name ?? '-' }}</div>
    <div>Destinations: {{ $trip->destinations ?? '-' }}</div>
  </div>
  <div class="card"><strong>Salesmen</strong>
    @forelse($trip->salesmen as $s)
      <div>{{ $s->employee?->name ?? 'Salesman' }} ({{ $s->employee?->employee_no ?? '-' }})</div>
    @empty
      <div class="muted">No salesmen assigned.</div>
    @endforelse
  </div>
  <div class="card"><strong>Settlement</strong>
    <div>Status: <span class="badge">{{ $trip->settlement?->status ?? 'not recorded' }}</span></div>
    <div>Settled at: {{ optional($trip->settlement?->settled_at)->format('Y-m-d H:i') ?? '-' }}</div>
  </div>
</div>

<h3>Stock Reconciliation</h3>
<table class="totals" style="margin-left:0;width:420px">
  <tr><td>Loaded Qty</td><td class="right">{{ number_format($summary['loaded_qty'],3) }}</td></tr>
  <tr><td>Sold Qty</td><td class="right">{{ number_format($summary['sold_qty'],3) }}</td></tr>
  <tr><td>Sellable Returned</td><td class="right">{{ number_format($summary['sellable_returned_qty'],3) }}</td></tr>
  <tr><td>Damaged Returned</td><td class="right">{{ number_format($summary['damaged_returned_qty'],3) }}</td></tr>
  <tr><td>Expired Returned</td><td class="right">{{ number_format($summary['expired_returned_qty'],3) }}</td></tr>
  <tr><td>Missing Qty</td><td class="right">{{ number_format($summary['missing_qty'],3) }}</td></tr>
  <tr><td><strong>Difference (Loaded - Accounted)</strong></td><td class="right"><strong>{{ number_format($summary['difference_qty'],3) }}</strong></td></tr>
</table>

<h3>Financial Summary</h3>
<table class="totals" style="margin-left:0;width:420px">
  <tr><td>Total Sales</td><td class="right">{{ number_format($summary['total_sales'],2) }}</td></tr>
  <tr><td>Cash Collected</td><td class="right">{{ number_format($summary['cash_collected'],2) }}</td></tr>
  <tr><td>Credit Sales / Outstanding</td><td class="right">{{ number_format($summary['credit_sales'],2) }}</td></tr>
  <tr><td>Trip Expenses</td><td class="right">{{ number_format($summary['expenses_total'],2) }}</td></tr>
  <tr><td>Commission Payable</td><td class="right">{{ number_format($summary['commission_payable'],2) }}</td></tr>
</table>

<h3>Return Verification Lines</h3>
<table>
  <thead><tr><th>#</th><th>Product</th><th>Batch</th><th class="right">Loaded</th><th class="right">Sold</th><th class="right">Sellable Ret.</th><th class="right">Damaged</th><th class="right">Expired</th><th class="right">Missing</th><th>Status</th></tr></thead>
  <tbody>
  @forelse($verifications as $i => $v)
    <tr>
      <td>{{ $i+1 }}</td>
      <td>{{ $v->variant?->product?->name ?? 'Product' }} {{ $v->variant?->name ? '- '.$v->variant->name : '' }}</td>
      <td>{{ $v->batch_no ?? '-' }}</td>
      <td class="right">{{ number_format((float)$v->loaded_qty,3) }}</td>
      <td class="right">{{ number_format((float)$v->sold_qty,3) }}</td>
      <td class="right">{{ number_format((float)$v->sellable_returned_qty,3) }}</td>
      <td class="right">{{ number_format((float)$v->damaged_returned_qty,3) }}</td>
      <td class="right">{{ number_format((float)$v->expired_returned_qty,3) }}</td>
      <td class="right">{{ number_format((float)$v->missing_qty,3) }}</td>
      <td>{{ $v->status }}</td>
    </tr>
  @empty
    <tr><td colspan="10" class="muted">No return verification rows recorded.</td></tr>
  @endforelse
  </tbody>
</table>

@if($trip->expenses->count() > 0)
<h3>Trip Expenses</h3>
<table>
  <thead><tr><th>#</th><th>Date</th><th>Type</th><th class="right">Amount</th><th>Notes</th></tr></thead>
  <tbody>
  @foreach($trip->expenses as $i => $e)
    <tr><td>{{ $i+1 }}</td><td>{{ optional($e->expense_date)->format('Y-m-d') }}</td><td>{{ $e->expense_type ?? '-' }}</td><td class="right">{{ number_format((float)$e->amount,2) }}</td><td>{{ $e->notes ?? '-' }}</td></tr>
  @endforeach
  </tbody>
</table>
@endif

<p class="muted" style="margin-top:24px">This is a system-generated settlement statement. Discrepancies (if any) are preserved and require authorized resolution.</p>
</body></html>
