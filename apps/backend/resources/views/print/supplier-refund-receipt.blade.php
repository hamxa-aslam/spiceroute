<!doctype html>
<html><head><meta charset="utf-8"><title>Supplier Refund Receipt - {{ $refund->refund_no }}</title>
<style>body{font-family:Arial,sans-serif;color:#222;margin:24px;font-size:13px}.header{display:flex;justify-content:space-between;border-bottom:2px solid #b45309;padding-bottom:12px;margin-bottom:16px}.brand{font-size:22px;font-weight:700;color:#b45309}.muted{color:#666}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{border:1px solid #ddd;padding:8px;text-align:left}th{background:#fff7ed}.right{text-align:right}.box{border:1px solid #ddd;padding:10px;border-radius:6px;margin:10px 0}@media print{.no-print{display:none}body{margin:0}}</style></head><body>
<div class="no-print" style="margin-bottom:12px"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="header"><div><div class="brand">SpiceRoute</div><div class="muted">Supplier Refund Receipt (Cash/Bank received from supplier)</div></div><div style="text-align:right"><div style="font-size:18px;font-weight:700">{{ $refund->refund_no }}</div><div class="muted">Received: {{ optional($refund->received_at)->format('Y-m-d') }}</div><div class="muted">Status: {{ $refund->status }}</div></div></div>
<div class="box">
  <div><strong>Supplier:</strong> {{ $refund->supplier?->name }}</div>
  <div><strong>Payment method:</strong> {{ $refund->paymentMethod?->name }}</div>
  <div><strong>Reference:</strong> {{ $refund->reference ?: '-' }}</div>
  <div><strong>Linked purchase:</strong> {{ $refund->purchase?->reference_no ?: ($refund->purchase_id ? '#'.$refund->purchase_id : '-') }}</div>
  <div><strong>Linked purchase return:</strong> {{ $refund->purchaseReturn?->return_no ?: ($refund->purchase_return_id ? '#'.$refund->purchase_return_id : '-') }}</div>
</div>
<table><thead><tr><th>Description</th><th class="right">Amount</th></tr></thead><tbody>
<tr><td>Refund received from supplier (separate cash/bank receipt; not supplier payment-out)</td><td class="right">{{ number_format((float)$refund->amount,2) }}</td></tr>
</tbody></table>
@if($refund->notes)<p><strong>Notes:</strong> {{ $refund->notes }}</p>@endif
<p class="muted">Accounting (on confirmation): Dr Cash/Bank, Cr Accounts Payable (reverses AP credit for refunded amount). Supports partial refunds; remaining balance stays as supplier credit.</p>
</body></html>
