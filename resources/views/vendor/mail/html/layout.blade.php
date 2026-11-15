@php
    $locale = app()->getLocale();
    $direction = $locale === 'ar' ? 'rtl' : 'ltr';
    $alignment = $locale === 'ar' ? 'right' : 'left';
    $content = (string) Illuminate\Mail\Markdown::parse($slot);
    // Receipt notifications already describe their purpose in the first line.
    // Promote that copy over the framework default, preserving custom greetings.
    $content = preg_replace_callback(
        '/\A<h1>'.preg_quote(e(__('auth::app.mail.heading')), '/').'<\/h1>\s*<p>([^<]+)<strong><code>/',
        fn ($match) => '<h1>'.rtrim($match[1], ". \t").'</h1><p><strong><code>',
        $content,
    );
    // A strongly emphasized code span is a receipt figure; ordinary code stays inline.
    $figureClass = str_contains($content, 'class="action"') ? 'receipt-value receipt-neutral' : 'receipt-value';
    $content = preg_replace(
        '/<p>([^<]*)<strong><code>([^<]+)<\/code><\/strong><\/p>/',
        '<p>$1</p><table class="receipt" role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td class="receipt-cell" align="'.$alignment.'"><span class="'.$figureClass.'" dir="ltr">$2</span></td></tr></table>',
        $content,
    );
    // Standalone reference codes (including gift-card codes) remain intact in RTL mail.
    $content = preg_replace('/<p>([A-Z0-9][A-Z0-9-]{5,})<\/p>/', '<p class="reference"><code dir="ltr">$1</code></p>', $content);
    $content = str_replace('<code>', '<code dir="ltr">', $content);
    $content = str_replace('<p></p>', '', $content);
@endphp
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:o="urn:schemas-microsoft-com:office:office" lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $direction }}">
<head>
<title>CartJoin</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<!--[if mso]>
<noscript><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
<![endif]-->
<style>
@media only screen and (max-width: 600px) {
    .wrapper-cell { padding: 20px !important; }
    .content-cell, .header, .footer-cell { padding: 20px !important; }
    .inner-body, .content, .footer { width: 100% !important; }
    .receipt-cell { padding: 20px !important; }
    .receipt-value { font-size: 16px !important; letter-spacing: 0 !important; }
    h1 { font-size: 28px !important; line-height: 40px !important; }
}
@media (prefers-color-scheme: dark) {
    body, .wrapper { background-color: #0b0b0c !important; }
    .inner-body { background-color: #151517 !important; }
    .receipt-cell, .panel-content { background-color: #0b0b0c !important; }
    .inner-body, .header, .footer-cell, .receipt-cell, .panel-content, .subcopy, .table th, .table td { border-color: rgba(242,239,233,0.12) !important; }
    h1, h2, h3, h4, p, li, code, strong, .header a, .receipt-neutral, .table td { color: #f2efe9 !important; }
    .footer p, .footer a, .subcopy p, .panel-content p, .salutation { color: #b9b4aa !important; }
    .receipt-value { color: #d8b978 !important; }
    .receipt-value.receipt-neutral { color: #f2efe9 !important; }
    a { color: #f2efe9 !important; }
    .button { background-color: #d8b978 !important; border-color: #d8b978 !important; color: #0b0b0c !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" dir="{{ $direction }}">
<tr>
<td class="wrapper-cell" align="center">
<!--[if mso]>
<table role="presentation" width="600" cellpadding="0" cellspacing="0"><tr><td>
<![endif]-->
<table class="inner-body" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}
<tr>
<td class="content-cell" align="{{ $alignment }}" dir="{{ $direction }}">
{!! $content !!}
{!! $subcopy ?? '' !!}
</td>
</tr>
{!! $footer ?? '' !!}
</table>
<!--[if mso]>
</td></tr></table>
<![endif]-->
</td>
</tr>
</table>
</body>
</html>
