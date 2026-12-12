<!doctype html>
<html><head><meta charset="utf-8"><title>Delivery Note {{ $invoice->invoice_no }}</title>
<style>body{font-family:Arial,sans-serif;color:#222;margin:24px;font-size:12px}.header{display:flex;justify-content:space-between;border-bottom:2px solid #b45309;padding-bottom:12px;margin-bottom:16px}.brand{font-size:22px;font-weight:700;color:#b45309}.muted{color:#666}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{border:1px solid #ddd;padding:6px 8px;text-align:left}th{background:#fff7ed}.right{text-align:right}.sign{margin-top:40px;display:flex;gap:40px}.sign div{flex:1;border-top:1px solid #999;padding-top:6px;color:#666}@media print{.no-print{display:none}body{margin:0}}</style></head><body>
<div class="no-print" style="margin-bottom:12px"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="header"><div><div class="brand">SpiceRoute</div><div class="muted">Delivery Note</div></div><div style="text-align:right"><div style="font-size:18px;font-weight:700">Delivery Note</div><div>Invoice: {{ $invoice->invoice_no }}</div><div class="muted">Date: {{ optional($invoice->invoice_date)->format('Y-m-d') }}</div></div></div>
<div style="display:flex;gap:24px;margin-bottom:12px"><div style="flex:1"><strong>Customer</strong><div>{{ $invoice->customer?->name }}</div><div class="muted">{{ $invoice->customer?->address }}</div><div class="muted">{{ $invoice->customer?->phone }}</div></div><div style="flex:1"><strong>Delivery</strong><div>Status: {{ $invoice->delivery_status }}</div><div>Warehouse: {{ $invoice->warehouse?->name }}</div><div>Location: {{ $invoice->stockLocation?->name }}</div></div></div>
<table><thead><tr><th>#</th><th>Product</th><th>SKU</th><th class="right">Qty</th><th>Notes</th></tr></thead><tbody>
@foreach($invoice->items as $i => $item)
<tr><td>{{ $i+1 }}</td><td>{{ $item->product_name_snapshot ?: $item->variant?->product?->name }} {{ $item->variant?->name ? '- '.$item->variant->name : '' }}</td><td>{{ $item->variant_sku_snapshot ?: $item->variant?->sku }}</td><td class="right">{{ number_format((float)$item->quantity,3) }}</td><td></td></tr>
@endforeach
</tbody></table>
<div class="sign"><div>Prepared by</div><div>Delivered by</div><div>Received by / Stamp</div></div>
</body></html>