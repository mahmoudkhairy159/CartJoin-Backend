<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Base loyalty domain exception. Subclasses set their own HTTP semantics via
 * getStatusCode() and renderable behaviour.
 */
abstract class LoyaltyException extends RuntimeException
{
    protected int $statusCode = 400;

    protected string $translationKey = 'loyalty::app.feature_unavailable';

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'statusCode' => $this->statusCode,
            'message' => $this->getMessage(),
        ], $this->statusCode);
    }

    public function getTranslationKey(): string
    {
        return $this->translationKey;
    }
}
