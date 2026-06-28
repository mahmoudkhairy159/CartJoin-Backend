<?php

declare(strict_types=1);

namespace Modules\Auth\App\Notifications\Vendor;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendVendorAdminResetPasswordOtpNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(protected $otpCode) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth::app.vendor.resetPassword.email.subject'))
            ->markdown('auth::emails.password_reset', [
                'otpCode' => $this->otpCode,
                'minutes' => 5,
                'logoUrl' => asset('logo.png'),
                'websiteName' => config('app.name'),
            ]);
    }

    public function toArray($notifiable): array
    {
        return ['otpCode' => $this->otpCode];
    }
}
