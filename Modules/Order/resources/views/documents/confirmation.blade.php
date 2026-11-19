<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'">
    <title>{{ __('order::confirmation.title') }} {{ $order->order_number }}</title>
    <style>
        body { max-width: 55rem; margin: 2rem auto; padding: 0 1rem; color: #17241e; font: 15px/1.55 system-ui, sans-serif; }
        h1 { margin-block: .2rem .5rem; line-height: 1.2; }
        header { border-bottom: 2px solid #17241e; padding-block-end: 1rem; }
        dl { display: grid; grid-template-columns: max-content 1fr; gap: .3rem 1rem; }
        dt, th { font-weight: 650; }
        dd { margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-block: 1.5rem; }
        th, td { text-align: start; padding: .45rem .55rem; border-bottom: 1px solid #bbc6be; overflow-wrap: anywhere; }
        tr { break-inside: avoid; }
        thead { display: table-header-group; }
        @media print { body { margin: 0; padding: 0; color: #000; } }
    </style>
</head>
<body>
    <main>
        <header>
            <div>{{ __('order::confirmation.operations') }}</div>
            <h1>{{ __('order::confirmation.title') }}</h1>
            <bdi>{{ $order->order_number }}</bdi>
        </header>
        <dl>
            <dt>{{ __('order::confirmation.status') }}</dt><dd>{{ $order->status?->label() }}</dd>
            <dt>{{ __('order::confirmation.payment') }}</dt><dd>{{ $order->payment_status?->label() }}</dd>
            @if ($order->placed_at)
                <dt>{{ __('order::confirmation.placed') }}</dt><dd><bdi>{{ $order->placed_at->toIso8601String() }}</bdi></dd>
            @endif
            <dt>{{ __('order::confirmation.as_of') }}</dt><dd><bdi>{{ $asOf }}</bdi></dd>
        </dl>
        <table>
            <thead><tr>
                <th scope="col">{{ __('order::confirmation.item') }}</th>
                <th scope="col">{{ __('order::confirmation.sku') }}</th>
                <th scope="col">{{ __('order::confirmation.quantity') }}</th>
                <th scope="col">{{ __('order::confirmation.refunded_quantity') }}</th>
            </tr></thead>
            <tbody>
                @forelse ($order->items as $item)
                    <tr>
                        <td>{{ $item->product_name ?: $item->sku }} @if($item->variant_name)<small>{{ $item->variant_name }}</small>@endif</td>
                        <td><bdi>{{ $item->sku }}</bdi></td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $item->refunded_qty ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">{{ __('order::confirmation.no_items') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <dl>
            <dt>{{ __('order::confirmation.total') }}</dt>
            <dd><bdi>{{ $order->payable_total }} {{ $order->currency?->code }}</bdi></dd>
            <dt>{{ __('order::confirmation.refunded_total') }}</dt>
            <dd><bdi>{{ $order->refunded_total ?? '0.00' }} {{ $order->currency?->code }}</bdi></dd>
        </dl>
    </main>
</body>
</html>
