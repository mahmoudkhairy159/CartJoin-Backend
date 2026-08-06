<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Exceptions;

/**
 * A required cross-module Wallet integration is unavailable.
 * Maps to HTTP 503.
 */
final class WalletIntegrationUnavailableException extends WalletException
{
    protected int $statusCode = 503;

    protected string $errorCode = 'wallet-integration-unavailable';

    protected string $translationKey = 'wallet::app.wallet-integration-unavailable';
}
