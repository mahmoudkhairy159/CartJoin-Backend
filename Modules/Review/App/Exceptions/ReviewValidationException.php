<?php

declare(strict_types=1);

namespace Modules\Review\App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Raised when a review submission or vendor reply fails a domain rule —
 * most often verified-purchase (REQ-071-001) or the one-reply-per-review /
 * one-vote-per-user constraints. Carries a machine-readable `reason` key the
 * controller surfaces as a 422, never a 403, so the caller learns *why*
 * their attempt failed without leaking the existence of cross-scope data.
 */
class ReviewValidationException extends Exception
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
