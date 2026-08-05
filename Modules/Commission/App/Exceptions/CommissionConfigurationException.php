<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Base class for commission domain exceptions so callers may catch the
 * family with a single type, while the dispatcher still gets the precise
 * subclass for logging and HTTP mapping.
 *
 * Implements render() per the project's established convention (see
 * Modules\Refund\App\Exceptions\InvalidRefundTransitionException) — without
 * this, every domain exception thrown from a controller action would bubble
 * to Laravel's default handler as an uncaught 500 instead of the {errors,
 * message, statusCode} envelope the API contract requires. Subclasses that
 * need a different status (409 for a conflict, e.g. CommissionRuleInUseException)
 * override statusCode() and errorKey().
 */
class CommissionConfigurationException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'statusCode' => $this->statusCode(),
            'errors' => [
                $this->errorKey() => [$this->getMessage()],
            ],
        ], $this->statusCode());
    }

    protected function statusCode(): int
    {
        return 422;
    }

    protected function errorKey(): string
    {
        return 'commission';
    }
}
