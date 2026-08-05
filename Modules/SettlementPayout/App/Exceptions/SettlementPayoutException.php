<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Base for SettlementPayout domain exceptions. Carries a stable error code so
 * callers (and tests) can match on the failure reason without parsing text.
 *
 * Implements render() per the project's established convention (see
 * Modules\Commission\App\Exceptions\CommissionConfigurationException) —
 * without this, every business-rule failure (invalid transition, duplicate
 * period, ineligible approval, immutable line) would bubble to Laravel's
 * default handler as an uncaught 500 instead of the {errors, message,
 * statusCode} envelope the API contract requires. Subclasses override
 * statusCode() for a different HTTP status (409 for conflicts).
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

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'statusCode' => $this->statusCode(),
            'errors' => [
                $this->errorCode() => [$this->getMessage()],
            ],
        ], $this->statusCode());
    }

    protected function statusCode(): int
    {
        return 422;
    }
}
