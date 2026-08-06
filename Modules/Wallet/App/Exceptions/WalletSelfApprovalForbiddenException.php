<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Exceptions;

/**
 * The requester attempted to approve/reject their own adjustment (US4).
 * Maps to HTTP 403.
 */
final class WalletSelfApprovalForbiddenException extends WalletException
{
    protected int $statusCode = 403;

    protected string $errorCode = 'wallet-self-approval-forbidden';

    protected string $translationKey = 'wallet::app.wallet-self-approval-forbidden';
}
