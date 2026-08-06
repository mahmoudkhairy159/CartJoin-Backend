<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Exceptions;

/**
 * Wallet account or resource not found / inaccessible (wrong tenant/owner).
 * Maps to HTTP 404 (anti-enumeration: indistinguishable from missing).
 */
final class WalletNotFoundException extends WalletException
{
    protected int $statusCode = 404;

    protected string $errorCode = 'wallet-not-found';

    protected string $translationKey = 'wallet::app.wallet-not-found';
}
