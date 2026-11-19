<!doctype html>
<html lang="{{ $locale }}" dir="{{ in_array($locale, ['ar', 'he', 'fa', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $creditNote->credit_note_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #ddd; padding: 6px 8px; text-align: left; }
        th { background: #f5f5f5; }
        .totals td { border: none; }
        .totals .label { text-align: right; font-weight: bold; }
        .header { display: flex; justify-content: space-between; margin-bottom: 16px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Credit Note {{ $creditNote->credit_note_number }}</h1>
        <div class="muted">{{ $creditNote->issued_at }}</div>
    </div>

    <p class="muted">Corrects invoice {{ $creditNote->invoice?->invoice_number }}</p>

    <table>
        <thead>
            <tr>
                <th>Qty</th>
                <th>Amount</th>
                <th>Tax</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($creditNote->items as $item)
                <tr>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ $item->amount }}</td>
                    <td>{{ $item->tax_amount }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td></td><td class="label">Subtotal</td><td>{{ $creditNote->subtotal }}</td></tr>
        @if (bccomp((string) $creditNote->shipping_total, '0.00', 2) > 0)
            <tr><td></td><td class="label">{{ __('invoice::app.credit-note.shipping') }}</td><td>{{ $creditNote->shipping_total }}</td></tr>
        @endif
        <tr><td></td><td class="label">Tax</td><td>{{ $creditNote->tax_total }}</td></tr>
        <tr><td></td><td class="label">Grand Total</td><td>{{ $creditNote->grand_total }}</td></tr>
    </table>
</body>
</html>
