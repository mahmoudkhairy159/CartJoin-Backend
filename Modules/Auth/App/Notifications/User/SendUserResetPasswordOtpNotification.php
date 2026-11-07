<?php

declare(strict_types=1);

namespace Modules\Auth\App\Notifications\User;

use App\Notifications\Channels\SmsMisrChannel;
use App\Notifications\Messages\SmsMisrMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendUserResetPasswordOtpNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        protected string $otpCode,
        protected ?string $mobile = null,
        protected int $validForMinutes = 5,
    ) {}

    public function via($notifiable): array
    {
        if ($this->mobile !== null) {
            return [SmsMisrChannel::class];
        }

        return $notifiable->email ? ['mail'] : [];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth::app.user.resetPassword.email.subject'))
            ->markdown('auth::emails.password_reset', [
                'otpCode' => $this->otpCode,
                'minutes' => $this->validForMinutes,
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
