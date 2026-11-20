<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Support;

final class PayoutBankIdentity
{
    public static function transfer(string $reference): string
    {
        return hash('sha256', json_encode([strtoupper(trim($reference))], JSON_THROW_ON_ERROR));
    }

    public static function fingerprint(array $value, ?string $key = null): string
    {
        return hash_hmac('sha256', json_encode($value, JSON_THROW_ON_ERROR), $key ?? app('encrypter')->getKey());
    }

    public static function matches(?string $fingerprint, array $value): bool
    {
        if ($fingerprint === null) {
            return false;
        }

        foreach (app('encrypter')->getAllKeys() as $key) {
            if (hash_equals($fingerprint, self::fingerprint($value, $key))) {
                return true;
            }
        }

        return false;
    }
}
