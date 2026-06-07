<?php

namespace Modules\Admin\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class SendAdminResetPasswordOtpNotification extends  Notification implements ShouldQueue
{
    use Queueable;
    protected $otpCode;

    public function __construct($otpCode)
    {
        $this->otpCode = $otpCode;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }


    public function toMail($notifiable)
    {

        return (new MailMessage)
            ->subject(__('admin::app.auth.reset_password_otp.subject'))
            ->markdown('admin::emails.password_reset', [
                'otpCode' => $this->otpCode,
                'minutes' => 5,
                'logoUrl' => asset( 'logo.png'),
                'websiteName' => 'Al-Ouf',
            ]);
    }

    public function toArray($notifiable)
    {

        return [
            'otpCode' => $this->otpCode
        ];
    }


}