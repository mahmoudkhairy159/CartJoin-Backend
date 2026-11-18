<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services;

use App\Services\SmsMisrOtpSender;
use Modules\Notification\App\Contracts\SmsTransportInterface;

/** Framework-channel bridge; simulated OTPs never leave the private local cache. */
final class TestOtpSender extends SmsMisrOtpSender
{
    public function __construct(private readonly SmsTransportInterface $transport) {}

    public function send(string $mobile, string $otp): bool
    {
        return $this->transport->send($mobile, 'CartJoin test verification', 'TEST ONLY — CartJoin verification code: '.$otp);
    }
}
