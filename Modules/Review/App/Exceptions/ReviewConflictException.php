<?php

declare(strict_types=1);

namespace Modules\Review\App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

final class ReviewConflictException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(__('review::app.conflicts.'.$reason));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'success' => false,
            'statusCode' => 409,
            'errors' => [$this->reason],
        ], 409);
    }
}
