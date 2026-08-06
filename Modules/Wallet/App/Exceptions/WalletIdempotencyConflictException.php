<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Exceptions;

/**
 * An idempotency/source key was reused with a changed canonical payload.
 * Maps to HTTP 409. Distinct from a safe replay (which returns the original).
 */
final class WalletIdempotencyConflictException extends WalletException
{
    protected int $statusCode = 409;

    protected string $errorCode = 'wallet-idempotency-conflict';

    protected string $translationKey = 'wallet::app.wallet-idempotency-conflict';
}
