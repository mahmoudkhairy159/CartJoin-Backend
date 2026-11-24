<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ __('notification::campaign.unsubscribe_title', [], $locale) }}</title>
</head>
<body>
<main>
    <h1>{{ __('notification::campaign.unsubscribe_title', [], $locale) }}</h1>
    @if ($complete)
        <p>{{ __('notification::campaign.unsubscribe_done', [], $locale) }}</p>
    @else
        <form action="{{ $action }}" method="post">
            @csrf
            <button type="submit">{{ __('notification::campaign.unsubscribe_confirm', [], $locale) }}</button>
        </form>
    @endif
</main>
</body>
</html>
