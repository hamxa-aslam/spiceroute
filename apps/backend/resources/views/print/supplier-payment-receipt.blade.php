<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Supplier Payment Receipt {{ $payment->payment_no }}</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 24px; color: #111; font-size: 13px; }
    h1 { margin: 0 0 4px; font-size: 22px; }
    .muted { color: #555; }
    .row { display: flex; justify-content: space-between; gap: 16px; margin: 12px 0; }
    table { width: 100%; border-collapse: collapse; margin-top: 16px; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    th { background: #f7f7f7; }
    .total { margin-top: 16px; font-size: 16px; font-weight: bold; }
    @media print { .no-print { display:none; } body { margin: 0; } }
  </style>
</head>
<body>
  <div class="no-print" style="margin-bottom:12px;"><button onclick="window.print()">Print / Save as PDF</button></div>
  <h1>Supplier Payment Receipt</h1>
  <div class="muted">SpiceRoute</div>
  <div class="row">
    <div>
      <div><strong>Receipt No:</strong> {{ $payment->payment_no ?? ('#'.$payment->id) }}</div>
      <div><strong>Date:</strong> {{ $payment->paid_at?->format('Y-m-d') ?? $payment->paid_at }}</div>
      <div><strong>Status:</strong> {{ $payment->status }}</div>
    </div>
    <div>
      <div><strong>Supplier:</strong> {{ $payment->supplier?->name ?? $payment->supplier_id }}</div>
      <div><strong>Method:</strong> {{ $payment->paymentMethod?->name ?? $payment->payment_method_id }}</div>
      <div><strong>Reference:</strong> {{ $payment->reference ?? '—' }}</div>
    </div>
  </div>
  <table>
    <thead><tr><th>Description</th><th>Linked Purchase</th><th>Linked Return</th><th>Amount</th></tr></thead>
    <tbody>
      <tr>
        <td>Supplier payment</td>
        <td>{{ $payment->purchase?->reference_no ?? ($payment->purchase_id ? '#'.$payment->purchase_id : '—') }}</td>
        <td>{{ $payment->purchase_return_id ? '#'.$payment->purchase_return_id : '—' }}</td>
        <td>{{ number_format((float)$payment->amount, 2) }}</td>
      </tr>
    </tbody>
  </table>
  <div class="total">Total Paid: {{ number_format((float)$payment->amount, 2) }}</div>
</body>
</html>
