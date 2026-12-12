<!doctype html>
<html><head><meta charset="utf-8"><title>{{ $title }} - SpiceRoute</title>
<style>
body{font-family:Arial,sans-serif;color:#222;margin:24px;font-size:11px}
.header{display:flex;justify-content:space-between;border-bottom:2px solid #b45309;padding-bottom:12px;margin-bottom:16px}
.brand{font-size:22px;font-weight:700;color:#b45309}
.muted{color:#666}
h1{font-size:18px;margin:0}
table{width:100%;border-collapse:collapse;margin-top:12px}
th,td{border:1px solid #ddd;padding:5px 6px;text-align:left;vertical-align:top}
th{background:#fff7ed;font-size:10px;text-transform:uppercase;letter-spacing:.03em}
.right{text-align:right}
.summary{display:flex;flex-wrap:wrap;gap:12px;margin:10px 0}
.summary .item{border:1px solid #eadfce;background:#fffaf2;padding:6px 10px;min-width:120px}
.summary .label{font-size:9px;text-transform:uppercase;color:#666}
.summary .value{font-size:13px;font-weight:700;color:#333}
.filters{margin:6px 0 10px;font-size:10px;color:#555}
@media print{.no-print{display:none} body{margin:10px} @page{margin:10mm}}
</style></head><body>
<div class="no-print" style="margin-bottom:12px"><button onclick="window.print()">Print / Save as PDF</button></div>
<div class="header">
  <div><div class="brand">SpiceRoute</div><div class="muted">Wholesale Distribution</div></div>
  <div style="text-align:right"><h1>{{ $title }}</h1><div class="muted">Generated: {{ $generatedAt }}</div></div>
</div>
@if(!empty($filters))
  <div class="filters"><strong>Filters:</strong>
    @foreach($filters as $k => $v)
      @if($v !== null && $v !== '')
        <span>{{ str_replace('_',' ',$k) }}: {{ is_array($v) ? json_encode($v) : $v }}</span>@if(!$loop->last) | @endif
      @endif
    @endforeach
  </div>
@endif
@if(!empty($summary))
  <div class="summary">
    @foreach($summary as $k => $v)
      @if(!is_array($v) && !is_object($v))
        <div class="item"><div class="label">{{ str_replace('_',' ',$k) }}</div><div class="value">{{ is_numeric($v) ? $v : (string)$v }}</div></div>
      @endif
    @endforeach
  </div>
@endif
@if(!empty($rows))
  @php $cols = array_keys((array) $rows[0]); @endphp
  <table>
    <thead><tr>@foreach($cols as $col)<th>{{ str_replace('_',' ',$col) }}</th>@endforeach</tr></thead>
    <tbody>
      @foreach($rows as $row)
        @php $rowArr = (array) $row; @endphp
        <tr>
          @foreach($cols as $col)
            @php $val = $rowArr[$col] ?? ''; @endphp
            <td class="{{ is_numeric($val) ? 'right' : '' }}">{{ is_array($val) || is_object($val) ? json_encode($val) : $val }}</td>
          @endforeach
        </tr>
      @endforeach
    </tbody>
  </table>
  <div class="muted" style="margin-top:8px">Rows: {{ count($rows) }}</div>
@else
  <p class="muted">No rows for the selected filters.</p>
@endif
</body></html>
