<?php

declare(strict_types=1);

namespace Modules\Order\App\Exceptions;

use Modules\Order\App\Enums\OrderStatus;
use RuntimeException;

class InvalidOrderStatusTransitionException extends RuntimeException
{
    public function render(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['success' => false, 'statusCode' => 422, 'message' => $this->getMessage()], 422);
    }

    public function __construct(
        OrderStatus $from,
        OrderStatus $to,
        string $reason = '',
    ) {
        $detail = $reason ?: "Transition from '{$from->value}' to '{$to->value}' is not allowed.";
        parent::__construct($detail, 422);
    }
}
