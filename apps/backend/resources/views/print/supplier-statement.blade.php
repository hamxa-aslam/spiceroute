<!doctype html>
<html><head><meta charset="utf-8"><title>Supplier Statement - {{ $supplier->name }}</title>
<style>body{font-family:Arial,sans-serif;color:#222;margin:24px;font-size:12px}.header{display:flex;justify-content:space-between;border-bottom:2px solid #b45309;padding-bottom:12px;margin-bottom:16px}.brand{font-size:22px;font-weight:700;color:#b45309}.muted{color:#666}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{border:1px solid #ddd;padding:6px 8px;text-align:left}th{background:#fff7ed}.right{text-align:right}.summary{display:grid;grid-template-columns:repeat(6,1fr);gap:8px;margin:12px 0}.box{border:1px solid #ddd;padding:8px;border-radius:6px}.box .k{font-size:10px;color:#666;text-transform:uppercase}.box .v{font-weight:700;font-size:14px}@media print{.no-print{display:none}body{margin:0}}</style></head><body>
<div class="no-print" style="margin-bottom:12px"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="header"><div><div class="brand">SpiceRoute</div><div class="muted">Supplier Statement</div></div><div style="text-align:right"><div style="font-size:18px;font-weight:700">{{ $supplier->name }}</div><div class="muted">{{ $supplier->contact_person }}</div><div class="muted">{{ now()->format('Y-m-d') }}</div></div></div>
<div class="summary">
  <div class="box"><div class="k">Opening</div><div class="v">{{ number_format($opening,2) }}</div></div>
  <div class="box"><div class="k">Purchases</div><div class="v">{{ number_format($purchased,2) }}</div></div>
  <div class="box"><div class="k">Returns (credit)</div><div class="v">{{ number_format($returnedAmt,2) }}</div></div>
  <div class="box"><div class="k">Payments out</div><div class="v">{{ number_format($paid,2) }}</div></div>
  <div class="box"><div class="k">Refunds received</div><div class="v">{{ number_format($refundReceived ?? 0,2) }}</div></div>
  <div class="box"><div class="k">Closing (AP)</div><div class="v">{{ number_format($closing,2) }}</div></div>
</div>
<p class="muted">Closing = Opening + Purchases - Returns(credit) - Payments out + Refunds received (cash/bank refund reverses AP credit for the refunded amount).</p>
<h3>Purchases</h3>
<table><thead><tr><th>Date</th><th>No</th><th>Status</th><th class="right">Total</th></tr></thead><tbody>
@foreach($purchases as $p)<tr><td>{{ optional($p->purchase_date)->format('Y-m-d') }}</td><td>{{ $p->reference_no }}</td><td>{{ $p->status }}</td><td class="right">{{ number_format((float)$p->total,2) }}</td></tr>@endforeach
</tbody></table>
<h3>Purchase returns (AP credit)</h3>
<table><thead><tr><th>Date</th><th>No</th><th>Status</th><th class="right">Total</th></tr></thead><tbody>
@foreach($returns as $r)<tr><td>{{ optional($r->returned_at)->format('Y-m-d') }}</td><td>{{ $r->return_no }}</td><td>{{ $r->status }}</td><td class="right">{{ number_format((float)$r->total,2) }}</td></tr>@endforeach
</tbody></table>
<h3>Payments out to supplier</h3>
<table><thead><tr><th>Date</th><th>No</th><th>Status</th><th class="right">Amount</th><th>Reference</th></tr></thead><tbody>
@foreach($payments as $p)<tr><td>{{ optional($p->paid_at)->format('Y-m-d') }}</td><td>{{ $p->payment_no }}</td><td>{{ $p->status }}</td><td class="right">{{ number_format((float)$p->amount,2) }}</td><td>{{ $p->reference }}</td></tr>@endforeach
</tbody></table>
<h3>Refunds received from supplier (cash/bank)</h3>
<table><thead><tr><th>Date</th><th>No</th><th>Status</th><th class="right">Amount</th><th>Reference</th><th>Return</th></tr></thead><tbody>
@foreach(($refunds ?? []) as $r)<tr><td>{{ optional($r->received_at)->format('Y-m-d') }}</td><td>{{ $r->refund_no }}</td><td>{{ $r->status }}</td><td class="right">{{ number_format((float)$r->amount,2) }}</td><td>{{ $r->reference }}</td><td>{{ $r->purchase_return_id ? ('#'.$r->purchase_return_id) : '-' }}</td></tr>@endforeach
</tbody></table>
</body></html>
