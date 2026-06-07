<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Services\SmsMisrOtpSender;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SmsMisrChannel
{
    public function __construct(private readonly SmsMisrOtpSender $sender) {}

    public function send(object $notifiable, object $notification): void
    {
        if (! method_exists($notification, 'toSmsMisr')) {
            throw new RuntimeException('Missing toSmsMisr method on notification.');
        }

        $message = $notification->toSmsMisr($notifiable);
        if (! $message) {
            return;
        }

        try {
            $ok = $this->sender->send($message->mobile, $message->otp);
            if (! $ok) {
                Log::warning('SMSMisr channel failed to send OTP.', [
                    'notification' => get_class($notification),
                    'mobile' => $message->mobile,
                ]);
            }
        } catch (Throwable $e) {
            Log::error('SMSMisr channel threw exception.', [
                'notification' => get_class($notification),
                'mobile' => $message->mobile,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
