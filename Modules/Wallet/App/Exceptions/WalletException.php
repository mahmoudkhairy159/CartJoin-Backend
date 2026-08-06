<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Exceptions;

use RuntimeException;

/**
 * Base Wallet domain exception (T035).
 *
 * Subclasses set their own HTTP semantics via getStatusCode() and a stable
 * error code resolved against the `wallet::app.*` translation catalog.
 */
abstract class WalletException extends RuntimeException
{
    protected int $statusCode = 400;

    protected string $errorCode = 'wallet-not-found';

    protected string $translationKey = 'wallet::app.wallet-not-found';

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getTranslationKey(): string
    {
        return $this->translationKey;
    }
}
