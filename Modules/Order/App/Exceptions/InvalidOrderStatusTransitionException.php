<?php

declare(strict_types=1);

namespace Modules\Order\App\Exceptions;

use Illuminate\Http\JsonResponse;
use Modules\Order\App\Enums\OrderStatus;
use RuntimeException;

class InvalidOrderStatusTransitionException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'statusCode' => 422, 'message' => $this->getMessage()], 422);
    }

    public function __construct(
        OrderStatus $from,
        OrderStatus $to,
        string $reason = '',
    ) {
        $detail = $reason ?: __('order::app.errors.invalid-status-transition', ['from' => $from->value, 'to' => $to->value]);
        parent::__construct($detail, 422);
    }
}
