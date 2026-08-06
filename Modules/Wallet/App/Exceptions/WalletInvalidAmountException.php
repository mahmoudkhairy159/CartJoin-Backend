<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Exceptions;

/**
 * Amount format, precision, positivity, range, or currency mismatch.
 * Maps to HTTP 422.
 */
final class WalletInvalidAmountException extends WalletException
{
    protected int $statusCode = 422;

    protected string $errorCode = 'wallet-invalid-amount';

    protected string $translationKey = 'wallet::app.wallet-invalid-amount';

    public static function forCurrency(): self
    {
        $e = new self();
        $e->errorCode = 'wallet-currency-mismatch';
        $e->translationKey = 'wallet::app.wallet-currency-mismatch';

        return $e;
    }
}
