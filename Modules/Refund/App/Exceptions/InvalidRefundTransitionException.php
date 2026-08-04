<?php

declare(strict_types=1);

namespace Modules\Refund\App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class InvalidRefundTransitionException extends Exception
{
    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'statusCode' => 422,
            'errors' => [
                'status' => [$this->getMessage()],
            ],
        ], 422);
    }
}
