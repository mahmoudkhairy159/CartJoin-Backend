<?php

namespace Modules\Auth\App\Notifications\Admin;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendAdminResetPasswordOtpNotification extends Notification implements ShouldQueue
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
            ->subject(__('admin::app.auth.reset_password_otp.subject'))
            ->markdown('admin::emails.password_reset', [
                'otpCode'     => $this->otpCode,
                'minutes'     => 5,
                'logoUrl'     => asset('logo.png'),
                'websiteName' => 'Al-Ouf',
            ]);
    }

    public function toArray($notifiable): array
    {
        return ['otpCode' => $this->otpCode];
    }
}
