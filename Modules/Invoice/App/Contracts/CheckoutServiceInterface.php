<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Invoice\App\DTOs\CheckoutResult;
use Modules\Invoice\App\Exceptions\CheckoutPaymentException;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Models\OrderDraft;

interface CheckoutServiceInterface
{
    /**
     * Execute the full checkout orchestration.
     *
     * 079-multi-vendor-checkout: produces one `Order` per vendor group under
     * one umbrella `Invoice` (a single-vendor cart is the N=1 case of the
     * same model). Orders + invoice + coupon redemption + cart clearing are
     * committed in one transaction; payment is initiated against the
     * invoice only AFTER that commit so no row locks are held across the
     * gateway call.
     *
     * @param  int  $userId  Authenticated user placing the order.
     * @param  int  $tenantId  Resolved tenant context (never from request body).
     * @param  string  $idempotencyKey  Caller-supplied idempotency key (from Idempotency-Key header).
     * @param  array  $checkoutData  Checkout payload (shipping_method_id, billing_address, shipping_address, payment_method).
     * @return CheckoutResult `created` is false on an idempotency replay (the
     *                        original invoice is returned, payment is NOT
     *                        re-initiated); `paymentUnavailable` is true when
     *                        `PaymentInitiatorInterface` is unbound — the
     *                        invoice/orders still persist in `pending`.
     *
     * @throws CheckoutValidationException Cart/address/coupon problems — nothing is persisted.
     * @throws CheckoutPaymentException The Payment port threw after the invoice was committed;
     *                                  the invoice stays issued and the buyer retries via the pay endpoint.
     */
    public function checkout(int $userId, int $tenantId, string $idempotencyKey, array $checkoutData, ?GuestShoppingSession $guest = null): CheckoutResult;

    public function quoteDraft(OrderDraft $draft, array $checkoutData): array;

    public function checkoutDraft(OrderDraft $draft, array $checkoutData): CheckoutResult;
}
