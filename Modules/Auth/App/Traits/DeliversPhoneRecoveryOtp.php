<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use App\Notifications\Channels\SmsMisrChannel;
use App\Notifications\Messages\SmsMisrMessage;

trait DeliversPhoneRecoveryOtp
{
    public function via($notifiable): array
    {
        return $notifiable->phone ? [SmsMisrChannel::class] : ['mail'];
    }

    public function toSmsMisr($notifiable): SmsMisrMessage
    {
        return new SmsMisrMessage((string) $notifiable->phone, (string) $this->otpCode);
    }
}
