<?php

declare(strict_types=1);

namespace Modules\Auth\App\Support;

/**
 * SEC-006 — OTP codes must never be recoverable from persistent storage. A
 * deterministic keyed HMAC (not a salted password hash) is required here
 * because verification must locate/compare a specific code without knowing
 * it in advance; `hash_equals()` still guards the comparison itself against
 * timing attacks. The key is the application key, so a stolen database
 * backup alone (without the app key) cannot recover a usable code.
 */
final class OtpHash
{
    public static function make(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    public static function matches(string $code, ?string $hash): bool
    {
        if ($hash === null || $hash === '') {
            return false;
        }

        return hash_equals($hash, self::make($code));
    }
}
