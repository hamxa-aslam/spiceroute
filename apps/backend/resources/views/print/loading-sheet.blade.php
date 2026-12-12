<!doctype html>
<html><head><meta charset="utf-8"><title>Loading Sheet - {{ $loadingSheet->loading_no }}</title>
<style>body{font-family:Arial,sans-serif;color:#222;margin:24px;font-size:12px}.header{display:flex;justify-content:space-between;border-bottom:2px solid #b45309;padding-bottom:12px;margin-bottom:16px}.brand{font-size:22px;font-weight:700;color:#b45309}.muted{color:#666}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{border:1px solid #ddd;padding:6px 8px;text-align:left}th{background:#fff7ed}.right{text-align:right}.summary{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:12px 0}.box{border:1px solid #ddd;padding:8px;border-radius:6px}.box .k{font-size:10px;color:#666;text-transform:uppercase}.box .v{font-weight:700;font-size:14px}@media print{.no-print{display:none}body{margin:0}}</style></head><body>
<div class="no-print" style="margin-bottom:12px"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="header">
  <div><div class="brand">SpiceRoute</div><div class="muted">Loading Sheet</div></div>
  <div style="text-align:right">
    <div style="font-size:18px;font-weight:700">{{ $loadingSheet->loading_no }}</div>
    <div class="muted">Trip: {{ $loadingSheet->trip?->trip_no ?? '-' }}</div>
    <div class="muted">Warehouse: {{ $loadingSheet->warehouse?->name ?? '-' }}</div>
    <div class="muted">Date: {{ optional($loadingSheet->created_at)->format('Y-m-d') }}</div>
    <div class="muted">Status: {{ $loadingSheet->status }}</div>
  </div>
</div>
<div class="summary">
  <div class="box"><div class="k">Total Qty</div><div class="v">{{ number_format($summary['total_quantity'],3) }}</div></div>
  <div class="box"><div class="k">Total Cost</div><div class="v">{{ number_format($summary['total_cost'],2) }}</div></div>
  <div class="box"><div class="k">Potential Revenue</div><div class="v">{{ number_format($summary['potential_revenue'],2) }}</div></div>
  <div class="box"><div class="k">Potential Gross Margin</div><div class="v">{{ number_format($summary['potential_gross_margin'],2) }}</div></div>
</div>
<table>
  <thead><tr><th>#</th><th>Product</th><th>Variant</th><th>Batch</th><th>Expiry</th><th class="right">Qty</th><th class="right">Unit Cost</th><th class="right">Expected Price</th><th class="right">Line Cost</th><th class="right">Potential Revenue</th></tr></thead>
  <tbody>
  @foreach($loadingSheet->items as $i => $item)
    @php $qty=(float)$item->quantity; $cost=(float)($item->unit_cost ?? 0); $price=(float)($item->expected_selling_price ?? 0); @endphp
    <tr>
      <td>{{ $i+1 }}</td>
      <td>{{ $item->variant?->product?->name ?? '-' }}</td>
      <td>{{ $item->variant?->name ?? '-' }}</td>
      <td>{{ $item->batch_no ?? '-' }}</td>
      <td>{{ $item->expiry_date ? \Illuminate\Support\Carbon::parse($item->expiry_date)->format('Y-m-d') : '-' }}</td>
      <td class="right">{{ number_format($qty,3) }}</td>
      <td class="right">{{ number_format($cost,2) }}</td>
      <td class="right">{{ number_format($price,2) }}</td>
      <td class="right">{{ number_format($qty*$cost,2) }}</td>
      <td class="right">{{ number_format($qty*$price,2) }}</td>
    </tr>
  @endforeach
  </tbody>
</table>
</body></html>