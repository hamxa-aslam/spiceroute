<!doctype html>
<html><head><meta charset="utf-8"><title>Receipt {{ $payment->payment_no }}</title>
<style>
body{font-family:Arial,sans-serif;color:#222;margin:24px;font-size:12px} .header{display:flex;justify-content:space-between;border-bottom:2px solid #b45309;padding-bottom:12px;margin-bottom:16px} .brand{font-size:22px;font-weight:700;color:#b45309} .muted{color:#666} table{width:100%;border-collapse:collapse;margin-top:12px} th,td{border:1px solid #ddd;padding:6px 8px;text-align:left} th{background:#fff7ed} .right{text-align:right} .totals{width:280px;margin-left:auto;margin-top:12px} .totals td{border:none;padding:4px 0} .badge{display:inline-block;padding:2px 8px;border-radius:10px;background:#eee;font-size:11px} @media print{.no-print{display:none} body{margin:0}}
</style></head><body>
<div class="no-print" style="margin-bottom:12px"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="header"><div><div class="brand">SpiceRoute</div><div class="muted">Wholesale Distribution</div></div>
<div style="text-align:right"><div style="font-size:18px;font-weight:700">Payment Receipt</div><div>{{ $payment->payment_no }}</div><div class="muted">{{ optional($payment->received_at)->format('Y-m-d H:i') }}</div></div></div>
<div style="display:flex;gap:24px;margin-bottom:12px"><div style="flex:1"><strong>Customer</strong><div>{{ $payment->customer?->name }}</div><div class="muted">{{ $payment->customer?->business_name }}</div><div class="muted">{{ $payment->customer?->phone }}</div></div>
<div style="flex:1"><strong>Details</strong><div>Status: <span class="badge">{{ $payment->status }}</span></div><div>Method: {{ $payment->paymentMethod?->name ?? '—' }}</div><div>Reference: {{ $payment->reference ?: '—' }}</div><div>Invoice: {{ $payment->invoice?->invoice_no ?: '—' }}</div></div></div>
<table class="totals"><tr><td><strong>Amount Received</strong></td><td class="right"><strong>{{ number_format((float)$payment->amount,2) }}</strong></td></tr></table>
@if($payment->allocations && $payment->allocations->count())
<h3 style="margin-top:20px">Allocations</h3>
<table><thead><tr><th>Invoice</th><th class="right">Allocated Amount</th></tr></thead><tbody>
@foreach($payment->allocations as $alloc)
<tr><td>{{ $alloc->invoice?->invoice_no ?? '#'.$alloc->invoice_id }}</td><td class="right">{{ number_format((float)$alloc->amount,2) }}</td></tr>
@endforeach
</tbody></table>
@endif
<p class="muted" style="margin-top:24px">This is a system-generated document.</p>
</body></html>
