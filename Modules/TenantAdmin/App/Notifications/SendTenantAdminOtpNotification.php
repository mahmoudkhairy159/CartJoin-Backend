<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Auth\App\Traits\DeliversPhoneRecoveryOtp;

class SendTenantAdminOtpNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    protected $otpCode;

    public function __construct($otpCode)
    {
        $this->otpCode = $otpCode;
    }

    use DeliversPhoneRecoveryOtp;

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject(__('tenantadmin::app.tenant.auth.otp.otp_email_subject'))
            ->markdown('auth::emails.tenant_otp', [
                'otpCode' => $this->otpCode,
                'minutes' => 5,
                'logoUrl' => asset('logo.png'),
                'websiteName' => 'Al-Ouf',
            ]);
    }

    public function toArray($notifiable)
    {
        return [
            'otpCode' => $this->otpCode,
        ];
    }
}
