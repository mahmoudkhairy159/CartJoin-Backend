<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

use RuntimeException;

/**
 * Base for SettlementPayout domain exceptions. Carries a stable error code so
 * callers (and tests) can match on the failure reason without parsing text.
 */
abstract class SettlementPayoutException extends RuntimeException
{
    /**
     * Stable, machine-readable error code (kebab-case).
     */
    protected string $errorCode = 'settlement-payout.error';

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
