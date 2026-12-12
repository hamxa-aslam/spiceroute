<!doctype html>
<html><head><meta charset="utf-8"><title>Sales Return {{ $salesReturn->return_no }}</title>
<style>
body{font-family:Arial,sans-serif;color:#222;margin:24px;font-size:12px} .header{display:flex;justify-content:space-between;border-bottom:2px solid #b45309;padding-bottom:12px;margin-bottom:16px} .brand{font-size:22px;font-weight:700;color:#b45309} .muted{color:#666} table{width:100%;border-collapse:collapse;margin-top:12px} th,td{border:1px solid #ddd;padding:6px 8px;text-align:left} th{background:#fff7ed} .right{text-align:right} .totals{width:280px;margin-left:auto;margin-top:12px} .totals td{border:none;padding:4px 0} .badge{display:inline-block;padding:2px 8px;border-radius:10px;background:#eee;font-size:11px} @media print{.no-print{display:none} body{margin:0}}
</style></head><body>
<div class="no-print" style="margin-bottom:12px"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="header"><div><div class="brand">SpiceRoute</div><div class="muted">Wholesale Distribution</div></div>
<div style="text-align:right"><div style="font-size:18px;font-weight:700">Sales Return</div><div>{{ $salesReturn->return_no }}</div><div class="muted">{{ optional($salesReturn->returned_at)->format('Y-m-d') }}</div></div></div>
<div style="display:flex;gap:24px;margin-bottom:12px"><div style="flex:1"><strong>Customer</strong><div>{{ $salesReturn->customer?->name }}</div><div class="muted">{{ $salesReturn->customer?->business_name }}</div></div>
<div style="flex:1"><strong>Details</strong><div>Status: <span class="badge">{{ $salesReturn->status }}</span></div><div>Invoice: {{ $salesReturn->invoice?->invoice_no ?: '—' }}</div><div>Reason: {{ $salesReturn->reason ?: '—' }}</div></div></div>
<table><thead><tr><th>#</th><th>Product</th><th class="right">Qty</th><th class="right">Unit Price</th><th>Condition</th><th class="right">Line Total</th></tr></thead><tbody>
@foreach($salesReturn->items as $i => $item)
<tr><td>{{ $i+1 }}</td><td>{{ $item->variant?->product?->name }} - {{ $item->variant?->name }}</td><td class="right">{{ number_format((float)$item->quantity,3) }}</td><td class="right">{{ number_format((float)$item->unit_price,2) }}</td><td>{{ $item->condition }}</td><td class="right">{{ number_format((float)$item->line_total,2) }}</td></tr>
@endforeach
</tbody></table>
<table class="totals"><tr><td><strong>Total</strong></td><td class="right"><strong>{{ number_format((float)$salesReturn->total,2) }}</strong></td></tr></table>
@if($salesReturn->reason)<p><strong>Reason:</strong> {{ $salesReturn->reason }}</p>@endif
<p class="muted" style="margin-top:24px">This is a system-generated document.</p>
</body></html>
