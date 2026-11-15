@php
    $locale = app()->getLocale();
    $direction = $locale === 'ar' ? 'rtl' : 'ltr';
    $alignment = $locale === 'ar' ? 'right' : 'left';
    $brandDirection = preg_match('/[\x{0600}-\x{06FF}]/u', $websiteName) ? 'rtl' : 'ltr';
    $emailKey = 'auth::app.user.resetPassword.email';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ __($emailKey.'.subject') }}</title>
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:AllowPNG/>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <![endif]-->
    <style>
        body { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        @media only screen and (max-width: 600px) {
            .email-gutter { padding: 20px !important; }
            .email-header, .email-content, .email-footer { padding: 20px !important; }
            .email-title { font-size: 28px !important; line-height: 40px !important; }
            .otp-panel { padding: 20px !important; }
            .otp-code { font-size: 32px !important; letter-spacing: 4px !important; }
        }
        @media (prefers-color-scheme: dark) {
            body, .email-wrapper { background-color: #0b0b0c !important; }
            .email-card { background-color: #151517 !important; }
            .otp-panel { background-color: #0b0b0c !important; }
            .email-card, .email-header, .email-footer, .otp-panel { border-color: rgba(242,239,233,0.12) !important; }
            .email-wordmark, .email-title, .email-greeting { color: #f2efe9 !important; }
            .email-secondary { color: #b9b4aa !important; }
            .otp-code { color: #d8b978 !important; }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #f3f0ed; color: #181615; font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; font-weight: 400;">
    <table role="presentation" class="email-wrapper" width="100%" cellpadding="0" cellspacing="0" border="0" dir="{{ $direction }}" style="background-color: #f3f0ed;">
        <tr>
            <td class="email-gutter" align="center" style="padding: 40px 24px;">
                <!--[if mso]>
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td>
                <![endif]-->
                <table role="presentation" class="email-card" width="100%" cellpadding="0" cellspacing="0" border="0" style="width: 100%; max-width: 600px; background-color: #faf8f6; border: 1px solid #e9e5e0; border-radius: 12px; border-spacing: 0;">
                    <tr>
                        <td class="email-header" align="{{ $alignment }}" style="padding: 24px 32px; border-bottom: 1px solid #e9e5e0;">
                            <p class="email-wordmark" style="margin: 0; color: #181615; font-family: Georgia, 'Times New Roman', serif; font-size: 24px; line-height: 32px; font-weight: 500;"><span dir="{{ $brandDirection }}" style="unicode-bidi: isolate;">{{ $websiteName }}</span></p>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-content" align="{{ $alignment }}" style="padding: 32px;">
                            <h1 class="email-title" style="margin: 0 0 16px; color: #181615; font-family: Georgia, 'Times New Roman', serif; font-size: 32px; line-height: 44px; font-weight: 500;">{{ __($emailKey.'.subject') }}</h1>
                            <p class="email-greeting" style="margin: 0 0 24px; color: #181615; font-size: 16px; line-height: 28px; font-weight: 400;">{{ __($emailKey.'.greeting') }}</p>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td class="otp-panel" align="{{ $alignment }}" style="padding: 24px; background-color: #f3f0ed; border: 1px solid #ded8d1; border-radius: 8px;">
                                        <p class="email-secondary" style="margin: 0 0 12px; color: #5a5652; font-size: 14px; line-height: 24px; font-weight: 400;">{{ __($emailKey.'.code_label') }}</p>
                                        <p style="margin: 0;"><span class="otp-code" dir="ltr" style="display: inline-block; direction: ltr; unicode-bidi: isolate; color: #735724; font-family: 'IBM Plex Mono', Consolas, 'Courier New', monospace; font-size: 36px; line-height: 48px; font-weight: 500; font-variant-numeric: tabular-nums; letter-spacing: 8px;">{{ $otpCode }}</span></p>
                                    </td>
                                </tr>
                            </table>
                            <p class="email-secondary" style="margin: 16px 0 24px; color: #5a5652; font-size: 14px; line-height: 24px; font-weight: 400;">{!! str_replace(':minutes', '<span dir="ltr" style="unicode-bidi: isolate; font-variant-numeric: tabular-nums;">'.e($minutes).'</span>', e(__($emailKey.'.valid_for', ['minutes' => ':minutes']))) !!}</p>
                            <p class="email-secondary" style="margin: 0 0 8px; color: #5a5652; font-size: 14px; line-height: 24px; font-weight: 400;">{{ __($emailKey.'.security_title') }}</p>
                            <p class="email-secondary" style="margin: 0; color: #5a5652; font-size: 14px; line-height: 24px; font-weight: 400;">{{ __($emailKey.'.ignore') }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-footer" align="{{ $alignment }}" style="padding: 24px 32px; border-top: 1px solid #e9e5e0;">
                            <p class="email-secondary" style="margin: 0; color: #5a5652; font-size: 14px; line-height: 24px; font-weight: 400;">{!! str_replace(':website', '<span dir="'.$brandDirection.'" style="unicode-bidi: isolate;">'.e($websiteName).'</span>', e(__($emailKey.'.footer', ['website' => ':website']))) !!}</p>
                        </td>
                    </tr>
                </table>
                <!--[if mso]>
                </td></tr></table>
                <![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
