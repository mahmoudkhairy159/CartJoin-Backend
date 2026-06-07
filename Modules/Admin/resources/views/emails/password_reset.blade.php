<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>{{ __('admin::app.auth.reset_password_otp.subject') }}</title>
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
        /* Reset styles for email clients */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        /* Prevent iOS auto-zoom */
        input[type="text"],
        input[type="email"],
        input[type="password"],
        textarea {
            font-size: 16px !important;
        }

        /* Base styles */
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            line-height: 1.6;
            color: #333333;
            background-color: #f8fafc;
            direction: {{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }};
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
        }

        /* Table-based layout for email compatibility */
        .email-wrapper {
            width: 100%;
            background-color: #f8fafc;
            padding: 20px 0;
        }

        .email-container {
            max-width: 600px;
            margin: 0 auto;
            background-color: #ffffff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        /* Table structure for better email client support */
        .email-table {
            width: 100%;
            border-collapse: collapse;
            mso-table-lspace: 0pt;
            mso-table-rspace: 0pt;
        }

        /* Header styles with improved email client support */
        .header {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            background-color: #dc2626; /* Fallback for email clients that don't support gradients */
            color: #ffffff;
            padding: 40px 30px;
            text-align: center;
        }

        .header h1 {
            font-size: 28px;
            font-weight: 700;
            margin: 0 0 10px 0;
            color: #ffffff;
            line-height: 1.2;
        }

        .header p {
            font-size: 16px;
            margin: 0;
            color: #ffffff;
            opacity: 0.9;
        }

        /* Content area with proper spacing */
        .content {
            padding: 40px 30px;
            background-color: #ffffff;
        }

        /* OTP Code Section - Enhanced for better visibility */
        .otp-section {
            background-color: #fef2f2;
            border: 2px solid #dc2626;
            border-radius: 12px;
            padding: 30px;
            margin: 30px 0;
            text-align: center;
        }

        .otp-code {
            font-size: 36px;
            font-weight: 700;
            color: #991b1b;
            margin: 0;
            font-family: 'Courier New', monospace;
            letter-spacing: 4px;
            background-color: #ffffff;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #fecaca;
            display: inline-block;
            min-width: 200px;
        }

        .otp-label {
            font-size: 16px;
            color: #dc2626;
            margin-bottom: 15px;
            font-weight: 600;
        }

        .validity-info {
            background-color: #fef3c7;
            border: 1px solid #f59e0b;
            border-radius: 8px;
            padding: 15px;
            margin: 20px 0;
            text-align: center;
        }

        .validity-info p {
            color: #92400e;
            font-size: 14px;
            margin: 0;
            font-weight: 500;
        }

        /* Security notice */
        .security-notice {
            background-color: #fef2f2;
            border: 1px solid #fca5a5;
            border-radius: 8px;
            padding: 20px;
            margin: 30px 0;
        }

        .security-notice h4 {
            color: #dc2626;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
        }

        .security-notice h4::before {
            content: "🔒";
            margin-right: 8px;
        }

        .security-notice p {
            color: #dc2626;
            font-size: 14px;
            line-height: 1.6;
            margin: 0;
        }

        /* Action button */
        .action-button {
            display: inline-block;
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            background-color: #dc2626;
            color: #ffffff;
            text-decoration: none;
            padding: 15px 30px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 16px;
            margin: 20px 0;
            border: 0;
            outline: none;
            text-align: center;
        }

        .action-button:hover {
            background: linear-gradient(135deg, #b91c1c 0%, #991b1b 100%);
            background-color: #b91c1c;
        }

        /* Footer styles */
        .footer {
            background-color: #2d3748;
            color: #a0aec0;
            padding: 30px;
            text-align: center;
        }

        .footer h4 {
            color: #ffffff;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .footer p {
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        /* Logo styles with proper fallbacks */
        .logo {
            max-width: 150px;
            height: auto;
            margin-bottom: 20px;
            display: block;
            border: 0;
            outline: none;
        }

        /* Responsive design for mobile devices */
        @media only screen and (max-width: 600px) {
            .email-wrapper {
                padding: 0;
            }

            .email-container {
                margin: 0;
                border-radius: 0;
                width: 100% !important;
            }

            .header,
            .content,
            .footer {
                padding: 20px !important;
            }

            .header h1 {
                font-size: 24px !important;
            }

            .header p {
                font-size: 14px !important;
            }

            .otp-code {
                font-size: 28px !important;
                letter-spacing: 2px !important;
                min-width: 150px !important;
            }

            .action-button {
                display: block !important;
                width: 100% !important;
                text-align: center !important;
                padding: 15px 20px !important;
            }
        }

        /* Dark mode support */
        @media (prefers-color-scheme: dark) {
            body {
                background-color: #0f172a !important;
                color: #e2e8f0 !important;
            }

            .email-wrapper {
                background-color: #0f172a !important;
            }

            .email-container {
                background-color: #1e293b !important;
                color: #e2e8f0 !important;
                box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3) !important;
            }

            .header {
                background: linear-gradient(135deg, #991b1b 0%, #7f1d1d 100%) !important;
                background-color: #991b1b !important;
            }

            .content {
                background-color: #1e293b !important;
                color: #e2e8f0 !important;
            }

            .otp-section {
                background-color: #7f1d1d !important;
                border-color: #ef4444 !important;
            }

            .otp-code {
                background-color: #991b1b !important;
                color: #fca5a5 !important;
                border-color: #ef4444 !important;
            }

            .otp-label {
                color: #fca5a5 !important;
            }

            .validity-info {
                background-color: #78350f !important;
                border-color: #d97706 !important;
            }

            .validity-info p {
                color: #fbbf24 !important;
            }

            .security-notice {
                background-color: #7f1d1d !important;
                border-color: #ef4444 !important;
            }

            .security-notice h4 {
                color: #fca5a5 !important;
            }

            .security-notice p {
                color: #fca5a5 !important;
            }

            .action-button {
                background: linear-gradient(135deg, #b91c1c 0%, #991b1b 100%) !important;
                background-color: #b91c1c !important;
            }

            .action-button:hover {
                background: linear-gradient(135deg, #991b1b 0%, #7f1d1d 100%) !important;
                background-color: #991b1b !important;
            }

            .footer {
                background-color: #0f172a !important;
                color: #94a3b8 !important;
            }

            .footer h4 {
                color: #e2e8f0 !important;
            }

            .footer p {
                color: #cbd5e1 !important;
            }

            .greeting-message {
                color: #e2e8f0 !important;
            }
        }
    </style>
</head>

<body style="margin: 0; padding: 0; background-color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;">
    <!-- Email wrapper table for better email client compatibility -->
    <table role="presentation" class="email-wrapper" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f8fafc;">
        <tr>
            <td align="center" style="padding: 20px 0;">
                <!-- Main email container table -->
                <table role="presentation" class="email-container" cellpadding="0" cellspacing="0" border="0" width="600" style="max-width: 600px; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);">
                    <!-- Header Section -->
                    <tr>
                        <td class="header" style="background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%); background-color: #dc2626; color: #ffffff; padding: 40px 30px; text-align: center;">
                            <img src="https://dev.app.aloufapp.com/logo.png" alt="HNI Training Platform Logo" class="logo" style="max-width: 150px; height: auto; margin-bottom: 20px; display: block; border: 0; outline: none;">
                            <h1 style="font-size: 28px; font-weight: 700; margin: 0 0 10px 0; color: #ffffff; line-height: 1.2;">{{ __('admin::app.auth.reset_password_otp.subject') }}</h1>
                            <p style="font-size: 16px; margin: 0; color: #ffffff; opacity: 0.9;">{{ __('admin::app.auth.reset_password_otp.greeting_message') }}</p>
                        </td>
                    </tr>

                    <!-- Main Content Section -->
                    <tr>
                        <td class="content" style="padding: 40px 30px; background-color: #ffffff; color: #333333;">
                            <!-- Greeting Message -->
                            <div class="greeting-message" style="font-size: 18px; font-weight: 600; color: #2d3748; margin-bottom: 30px; text-align: center;">
                                {{ __('admin::app.auth.reset_password_otp.greeting_message') }}
                            </div>

                            <!-- OTP Code Section -->
                            <div class="otp-section" style="background-color: #fef2f2; border: 2px solid #dc2626; border-radius: 12px; padding: 30px; margin: 30px 0; text-align: center;">
                                <div class="otp-label" style="font-size: 16px; color: #dc2626; margin-bottom: 15px; font-weight: 600;">{{ __('admin::app.auth.reset_password_otp.your_otp_code_is', ['otp' => '']) }}</div>
                                <div class="otp-code" style="font-size: 36px; font-weight: 700; color: #991b1b; margin: 0; font-family: 'Courier New', monospace; letter-spacing: 4px; background-color: #ffffff; padding: 20px; border-radius: 8px; border: 1px solid #fecaca; display: inline-block; min-width: 200px;">{{ $otpCode }}</div>
                            </div>

                            <!-- Validity Information -->
                            <div class="validity-info" style="background-color: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; padding: 15px; margin: 20px 0; text-align: center;">
                                <p style="color: #92400e; font-size: 14px; margin: 0; font-weight: 500;">{{ __('admin::app.auth.reset_password_otp.otp_code_valid_for_x_minutes', ['minutes' => $minutes]) }}</p>
                            </div>

                            <!-- Security Notice -->
                            <div class="security-notice" style="background-color: #fef2f2; border: 1px solid #fca5a5; border-radius: 8px; padding: 20px; margin: 30px 0;">
                                <h4 style="color: #dc2626; font-size: 16px; font-weight: 600; margin-bottom: 10px; display: flex; align-items: center;">
                                    <span style="margin-right: 8px;">🔒</span>
                                    {{ __('admin::app.auth.reset_password_otp.security_notice_title', [], 'Security Notice') }}
                                </h4>
                                <p style="color: #dc2626; font-size: 14px; line-height: 1.6; margin: 0;">{{ __('admin::app.auth.reset_password_otp.ignore_message') }}</p>
                            </div>
                        </td>
                    </tr>

                    <!-- Footer Section -->
                    <tr>
                        <td class="footer" style="background-color: #2d3748; color: #a0aec0; padding: 30px; text-align: center;">
                            <h4 style="color: #ffffff; font-size: 18px; font-weight: 600; margin-bottom: 15px;">{{ __('admin::app.auth.reset_password_otp.footer_message', ['website' => $websiteName]) }}</h4>
                            <p style="font-size: 14px; line-height: 1.6; margin-bottom: 20px;">{{ $websiteName }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
