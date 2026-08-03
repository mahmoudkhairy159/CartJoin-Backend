<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Exceptions\CheckoutValidationException;
use Modules\Order\App\Models\Order;

interface CheckoutServiceInterface
{
    /**
     * Execute the full 8-step checkout orchestration.
     *
     * @param  int  $userId  Authenticated user placing the order.
     * @param  int  $tenantId  Resolved tenant context (never from request body).
     * @param  string  $idempotencyKey  Caller-supplied idempotency key (from Idempotency-Key header).
     * @param  array  $checkoutData  Checkout payload (shipping_method_id, billing_address, shipping_address).
     *
     * @throws CheckoutValidationException
     */
    public function checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): Order;
}
