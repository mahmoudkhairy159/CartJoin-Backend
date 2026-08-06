<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Exceptions;

/**
 * Operation not allowed in the current account/hold/adjustment state.
 * Maps to HTTP 409.
 */
final class WalletStateConflictException extends WalletException
{
    protected int $statusCode = 409;

    protected string $errorCode = 'wallet-state-conflict';

    protected string $translationKey = 'wallet::app.wallet-state-conflict';

    public static function forCode(string $errorCode, string $translationKey): self
    {
        $e = new self();
        $e->errorCode = $errorCode;
        $e->translationKey = $translationKey;

        return $e;
    }
}
