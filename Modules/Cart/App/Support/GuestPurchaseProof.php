<?php

declare(strict_types=1);

namespace Modules\Cart\App\Support;

final class GuestPurchaseProof
{
    public static function fingerprint(int $tenantId, int $invoiceId, string $phone): string
    {
        return hash_hmac('sha256', "guest-purchase:{$tenantId}:{$invoiceId}:{$phone}", (string) config('app.key'));
    }

    public static function trackingTarget(int $tenantId, int $orderId, string $phone): string
    {
        return substr(hash_hmac('sha256', "guest-tracking:{$tenantId}:{$orderId}:{$phone}", (string) config('app.key')), 0, 32);
    }

    public static function otpTarget(int $tenantId, int $invoiceId, string $phone): string
    {
        // The OTP repository scopes all operations by the stored target and purpose.
        return substr(self::fingerprint($tenantId, $invoiceId, $phone), 0, 32);
    }
}
