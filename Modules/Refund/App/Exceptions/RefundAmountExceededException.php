<?php

declare(strict_types=1);

namespace Modules\Refund\App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class RefundAmountExceededException extends Exception
{
    public function __construct(
        string $message = 'Refund amount exceeds remaining refundable balance.',
        public readonly ?string $requested = null,
        public readonly ?string $available = null,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'statusCode' => 422,
            'errors' => [
                'amount' => [$this->getMessage()],
                'requested' => $this->requested,
                'available' => $this->available,
            ],
        ], 422);
    }
}
