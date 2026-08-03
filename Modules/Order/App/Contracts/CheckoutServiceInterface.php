<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Cart\App\Exceptions\FeatureUnavailableException;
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
     * @throws FeatureUnavailableException When `PaymentInitiatorInterface` is
     *                                     unbound (051-payment not shipped). Raised only AFTER the
     *                                     transaction commits: the order is created and persists in
     *                                     `pending` / `payment_status = pending`, and the caller receives
     *                                     503 rather than a success it cannot act on. An idempotency
     *                                     replay never raises this — the original order is returned.
     */
    public function checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): Order;
}
