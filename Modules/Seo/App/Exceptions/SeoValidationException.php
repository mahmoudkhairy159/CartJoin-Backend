<?php

declare(strict_types=1);

namespace Modules\Seo\App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Raised when a redirect/meta operation fails a domain rule — most often the
 * redirect loop/chain rules (REQ-072-001). Carries a machine-readable
 * `reason` key the controller surfaces as a 422, never a 403, so the caller
 * learns *why* their attempt failed without leaking the existence of
 * cross-tenant data.
 */
class SeoValidationException extends Exception
{
    /**
     * @param  array<string, mixed>  $errors
     */
    public function __construct(
        string $message,
        public readonly string $reason,
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'statusCode' => 422,
            'errors' => $this->errors !== [] ? $this->errors : [$this->reason],
        ], 422);
    }
}
