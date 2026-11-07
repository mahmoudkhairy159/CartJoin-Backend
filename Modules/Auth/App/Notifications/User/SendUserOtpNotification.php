<?php

namespace Modules\Auth\App\Notifications\User;

use App\Notifications\Channels\SmsMisrChannel;
use App\Notifications\Messages\SmsMisrMessage;
use App\Support\CoreConfigValue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendUserOtpNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        protected string $otpCode,
        protected ?string $mobile = null
    ) {}

    public function via($notifiable): array
    {
        if (CoreConfigValue::bool('auth_user_sms_otp_enabled', (bool) config('user_auth.user.sms_otp_enabled', false))) {
            return [SmsMisrChannel::class];
        }

        return $notifiable->email ? ['mail'] : [];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth::app.user.otp.email.subject'))
            ->markdown('auth::emails.user_otp', [
                'otpCode' => $this->otpCode,
                'minutes' => CoreConfigValue::int('auth_user_otp_ttl_minutes', (int) config('user_auth.user.otp_ttl_minutes', 5)),
                'logoUrl' => asset('logo.png'),
                'websiteName' => config('app.name'),
            ]);
    }

    public function toSmsMisr($notifiable): SmsMisrMessage
    {
        $mobile = $this->mobile ?: (string) $notifiable->phone;

        return new SmsMisrMessage($mobile, $this->otpCode);
    }

    public function toArray($notifiable): array
    {
        return ['otpCode' => $this->otpCode];
    }
}
