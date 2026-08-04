<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Modules\OrderReturn\App\Enums\ReturnStatus;

/**
 * Raised before any write when a caller asks for a transition the documented
 * state machine does not contain (REQ-053-002).
 */
class InvalidReturnStatusTransitionException extends Exception
{
    public function __construct(
        public readonly ?ReturnStatus $from = null,
        public readonly ?ReturnStatus $to = null,
        string $message = '',
    ) {
        parent::__construct($message !== '' ? $message : sprintf(
            'A return cannot move from %s to %s.',
            $from?->name ?? 'unknown',
            $to?->name ?? 'unknown',
        ));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'statusCode' => 422,
            'errors' => [
                'status' => [$this->getMessage()],
                'from' => $this->from?->value,
                'to' => $this->to?->value,
            ],
        ], 422);
    }
}
