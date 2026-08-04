<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Raised when a return is requested for an order or line that fails the
 * policy (REQ-053-001). Carries the structured eligibility verdict so the
 * client learns *which* line failed and why, not merely that something did.
 */
class ReturnIneligibleException extends Exception
{
    /**
     * @param  array<string, mixed>  $eligibility
     */
    public function __construct(
        string $message = 'This order is not eligible for return.',
        public readonly array $eligibility = [],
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
                'lines' => [$this->getMessage()],
                'eligibility' => $this->eligibility,
            ],
        ], 422);
    }
}
