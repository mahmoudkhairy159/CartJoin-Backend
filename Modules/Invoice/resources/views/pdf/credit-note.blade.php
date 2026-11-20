<!doctype html>
@php($documentLabel = __('invoice::documents.credit-note', locale: $locale))
@php($currencyCode = $creditNote->invoice?->currency?->code ?? '')
<html lang="{{ $locale }}" dir="{{ in_array($locale, ['ar', 'he', 'fa', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $documentLabel }} {{ $creditNote->credit_note_number }}</title>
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
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $documentLabel }}</h1>
        <div>
            <div><bdi>{{ $creditNote->credit_note_number }}</bdi></div>
            <div class="muted">{{ $creditNote->issued_at }}</div>
        </div>
    </div>

    <p class="muted">{{ __('invoice::documents.corrects-invoice', ['number' => $creditNote->invoice?->invoice_number], locale: $locale) }}</p>

    @if ($currencyCode !== '')
        <p class="muted">{{ __('invoice::documents.currency', locale: $locale) }}: <bdi>{{ $currencyCode }}</bdi></p>
    @endif

    <table>
        <thead>
            <tr>
                <th>SKU</th>
                <th>{{ __('invoice::documents.item', locale: $locale) }}</th>
                <th>{{ __('invoice::documents.quantity', locale: $locale) }}</th>
                <th>{{ __('invoice::documents.amount', locale: $locale) }}</th>
                <th>{{ __('invoice::documents.tax', locale: $locale) }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($creditNote->items as $item)
                <tr>
                    <td>{{ $item->invoiceItem?->sku }}</td>
                    {{-- BE-2 item 7: bilingual via the invoice item's translations, same locale handling as the invoice PDF. --}}
                    <td>{{ $item->invoiceItem?->translate($locale)->name ?? $item->invoiceItem?->sku }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num"><bdi>{{ $item->amount }} {{ $currencyCode }}</bdi></td>
                    <td class="num"><bdi>{{ $item->tax_amount }} {{ $currencyCode }}</bdi></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td></td><td class="label">{{ __('invoice::documents.subtotal', locale: $locale) }}</td><td class="num"><bdi>{{ $creditNote->subtotal }} {{ $currencyCode }}</bdi></td></tr>
        @if (bccomp((string) $creditNote->shipping_total, '0.00', 2) > 0)
            <tr><td></td><td class="label">{{ __('invoice::documents.shipping', locale: $locale) }}</td><td class="num"><bdi>{{ $creditNote->shipping_total }} {{ $currencyCode }}</bdi></td></tr>
        @endif
        <tr><td></td><td class="label">{{ __('invoice::documents.tax', locale: $locale) }}</td><td class="num"><bdi>{{ $creditNote->tax_total }} {{ $currencyCode }}</bdi></td></tr>
        <tr><td></td><td class="label">{{ __('invoice::documents.grand-total', locale: $locale) }}</td><td class="num"><bdi>{{ $creditNote->grand_total }} {{ $currencyCode }}</bdi></td></tr>
    </table>
</body>
</html>
