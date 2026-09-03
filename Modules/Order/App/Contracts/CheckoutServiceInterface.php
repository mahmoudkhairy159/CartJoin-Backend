<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Exceptions\CheckoutValidationException;

interface CheckoutServiceInterface
{
    /**
     * Execute the full checkout orchestration.
     *
     * 079-multi-vendor-checkout: produces one `Order` per vendor group under
     * one umbrella `Invoice` (a single-vendor cart is the N=1 case of the
     * same model) and returns that `Invoice`, not an `Order`.
     *
     * @param  int  $userId  Authenticated user placing the order.
     * @param  int  $tenantId  Resolved tenant context (never from request body).
     * @param  string  $idempotencyKey  Caller-supplied idempotency key (from Idempotency-Key header).
     * @param  array  $checkoutData  Checkout payload (shipping_method_id, billing_address, shipping_address).
     *
     * @throws CheckoutValidationException
     * @throws FeatureUnavailableException When `PaymentInitiatorInterface` is
     *                                     unbound (051-payment not shipped). Raised only AFTER the
     *                                     transaction commits: the orders/invoice are created and persist
     *                                     in `pending` / `payment_status = pending`, and the caller
     *                                     receives 503 rather than a success it cannot act on. An
     *                                     idempotency replay never raises this — the original invoice is
     *                                     returned.
     */
    public function checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData): Invoice;
}
