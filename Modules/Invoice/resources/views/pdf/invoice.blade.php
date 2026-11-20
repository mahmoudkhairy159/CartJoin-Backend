<!doctype html>
@php($documentLabel = __('invoice::documents.'.strtolower($invoice->documentStatus()?->name ?? 'invoice'), locale: $locale))
@php($currencyCode = $invoice->currency?->code ?? '')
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
        .num { text-align: right; white-space: nowrap; }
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

    <p class="muted">{{ __('invoice::documents.currency', locale: $locale) }}: <bdi>{{ $currencyCode }}</bdi></p>

    <table>
        <thead>
            <tr>
                <th>SKU</th>
                <th>{{ __('invoice::documents.item', locale: $locale) }}</th>
                <th>{{ __('invoice::documents.quantity', locale: $locale) }}</th>
                <th>{{ __('invoice::documents.unit-price', locale: $locale) }}</th>
                <th>{{ __('invoice::documents.tax-rate', locale: $locale) }}</th>
                <th>{{ __('invoice::documents.tax', locale: $locale) }}</th>
                <th>{{ __('invoice::documents.total', locale: $locale) }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->sku }}</td>
                    <td>{{ $item->translate($locale)->name ?? $item->sku }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    {{-- BE-2 item 7: unit price at exactly 2dp with the currency code. --}}
                    <td class="num"><bdi>{{ number_format((float) $item->unit_price, 2, '.', '') }} {{ $currencyCode }}</bdi></td>
                    {{-- BE-2 item 7: the per-line tax rate, not just the tax amount. --}}
                    <td class="num">{{ number_format((float) $item->tax_rate, 2, '.', '') }}%</td>
                    <td class="num"><bdi>{{ $item->tax_amount }} {{ $currencyCode }}</bdi></td>
                    <td class="num"><bdi>{{ $item->line_total }} {{ $currencyCode }}</bdi></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td></td><td class="label">{{ __('invoice::documents.subtotal', locale: $locale) }}</td><td class="num"><bdi>{{ $invoice->subtotal }} {{ $currencyCode }}</bdi></td></tr>
        <tr><td></td><td class="label">{{ __('invoice::documents.discount', locale: $locale) }}</td><td class="num"><bdi>{{ $invoice->discount_total }} {{ $currencyCode }}</bdi></td></tr>
        <tr><td></td><td class="label">{{ __('invoice::documents.tax', locale: $locale) }}</td><td class="num"><bdi>{{ $invoice->tax_total }} {{ $currencyCode }}</bdi></td></tr>
        <tr><td></td><td class="label">{{ __('invoice::documents.shipping', locale: $locale) }}</td><td class="num"><bdi>{{ $invoice->shipping_total }} {{ $currencyCode }}</bdi></td></tr>
        <tr><td></td><td class="label">{{ __('invoice::documents.grand-total', locale: $locale) }}</td><td class="num"><bdi>{{ $invoice->grand_total }} {{ $currencyCode }}</bdi></td></tr>
    </table>

    @if (! empty($invoice->issuer_snapshot['footer_terms']))
        <div class="footer">{{ $invoice->issuer_snapshot['footer_terms'] }}</div>
    @endif
</body>
</html>
