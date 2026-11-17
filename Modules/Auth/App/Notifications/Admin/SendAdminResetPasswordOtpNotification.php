<?php

declare(strict_types=1);

namespace Modules\Auth\App\Notifications\Admin;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Auth\App\Traits\DeliversPhoneRecoveryOtp;

class SendAdminResetPasswordOtpNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(protected $otpCode) {}

    use DeliversPhoneRecoveryOtp;

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('admin::app.auth.reset_password_otp.subject'))
            ->markdown('auth::emails.password_reset', [
                'otpCode' => $this->otpCode,
                'minutes' => 5,
                'logoUrl' => asset('logo.png'),
                'websiteName' => 'Al-Ouf',
            ]);
    }

    public function toArray($notifiable): array
    {
        return ['otpCode' => $this->otpCode];
    }
}
