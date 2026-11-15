@php
    // The framework supplies a greeting and sign-off even for plain ->line() mail.
    // Localize those defaults here while leaving explicitly supplied copy intact.
    $body = (string) $slot;
    $body = preg_replace('/\A\s*# '.preg_quote(e(__('Hello!')), '/').'\s*$/m', '# '.__('auth::app.mail.heading'), $body, 1);
    $body = preg_replace('/\A\s*# '.preg_quote(e(__('Whoops!')), '/').'\s*$/m', '# '.__('auth::app.mail.error_heading'), $body, 1);
    $body = str_replace(e(__('Regards,')).'<br>'."\n".e(config('app.name')), '<span class="salutation">'.e(__('auth::app.mail.salutation')).' <span dir="ltr">CartJoin</span></span>', $body);
@endphp
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">CartJoin</x-mail::header>
</x-slot:header>
{!! $body !!}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>{!! $subcopy !!}</x-mail::subcopy>
</x-slot:subcopy>
@endisset
<x-slot:footer>
<x-mail::footer>
<span dir="ltr">&copy; {{ date('Y') }} CartJoin</span> &middot; {{ __('auth::app.mail.footer') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
