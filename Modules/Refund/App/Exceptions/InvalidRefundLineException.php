<?php

declare(strict_types=1);

namespace Modules\Refund\App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * One or more requested order-item IDs did not resolve to the scoped order
 * (foreign, missing, or cross-tenant). Deliberately generic — never reveals
 * which IDs failed or why, to preserve tenant/order non-enumeration.
 */
class InvalidRefundLineException extends Exception
{
    public function __construct(string $message = 'One or more requested refund lines are invalid for this order.')
    {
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
            ],
        ], 422);
    }
}
