<!doctype html>
@php($documentLabel = __('invoice::documents.'.strtolower($invoice->documentStatus()?->name ?? 'invoice'), locale: $locale))
<html lang="{{ $locale }}" dir="{{ in_array($locale, ['ar', 'he', 'fa', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $documentLabel }} {{ $invoice->invoice_number }}</title>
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
        .footer { margin-top: 24px; font-size: 10px; color: #666; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>{{ $invoice->issuer_snapshot['legal_name'] ?? '' }}</h1>
            <div class="muted">{{ $invoice->issuer_snapshot['tax_registration_number'] ?? '' }}</div>
        </div>
        <div>
            <h1>{{ $documentLabel }}</h1>
            <div><bdi>{{ $invoice->invoice_number }}</bdi></div>
            <div class="muted">{{ $invoice->issued_at }}</div>
        </div>
    </div>

    <p>
        <strong>{{ $invoice->billing_snapshot['name'] ?? '' }}</strong><br>
        {{ $invoice->billing_snapshot['address_line_1'] ?? '' }}<br>
        {{ $invoice->billing_snapshot['city'] ?? '' }}, {{ $invoice->billing_snapshot['country'] ?? '' }}
    </p>

    <table>
        <thead>
            <tr>
                <th>SKU</th>
                <th>Item</th>
                <th>Qty</th>
                <th>Unit Price</th>
                <th>Tax</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->sku }}</td>
                    <td>{{ $item->translate($locale)->name ?? $item->sku }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ $item->unit_price }}</td>
                    <td>{{ $item->tax_amount }}</td>
                    <td>{{ $item->line_total }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td></td><td class="label">Subtotal</td><td>{{ $invoice->subtotal }}</td></tr>
        <tr><td></td><td class="label">Discount</td><td>{{ $invoice->discount_total }}</td></tr>
        <tr><td></td><td class="label">Tax</td><td>{{ $invoice->tax_total }}</td></tr>
        <tr><td></td><td class="label">Shipping</td><td>{{ $invoice->shipping_total }}</td></tr>
        <tr><td></td><td class="label">Grand Total</td><td>{{ $invoice->grand_total }}</td></tr>
    </table>

    @if (! empty($invoice->issuer_snapshot['footer_terms']))
        <div class="footer">{{ $invoice->issuer_snapshot['footer_terms'] }}</div>
    @endif
</body>
</html>
