<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Modules\Loyalty\App\DTOs\OrderLoyaltyRedemptionResult;
use Modules\Loyalty\App\DTOs\RedemptionPreviewResult;
use Modules\Loyalty\App\DTOs\RedemptionReservationResult;

/**
 * Producer-owned contract consumed by Cart/Order. Owned by Loyalty so no
 * consumer module ever touches Loyalty models or balances directly.
 */
interface LoyaltyCheckoutInterface
{
    /**
     * Side-effect-free preview of a redemption against the resolved cart total.
     */
    public function preview(int $tenantId, int $userId, int $cartId, int $currencyId, int $pointsRequested, string $cartTotal): RedemptionPreviewResult;

    /**
     * Create or update the active cart reservation atomically.
     */
    public function reserve(int $tenantId, int $userId, int $cartId, int $currencyId, int $pointsRequested, string $cartTotal, string $idempotencyKey, string $policyChecksum): RedemptionReservationResult;

    /**
     * Release the active cart reservation (idempotent).
     */
    public function releaseCart(int $tenantId, int $cartId, string $idempotencyKey): void;

    /**
     * Consume an order's active reservation exactly once on confirmation.
     */
    public function consume(int $tenantId, int $orderId, string $idempotencyKey): OrderLoyaltyRedemptionResult;

    /**
     * Release an order's active reservation on failure/cancellation.
     */
    public function releaseOrder(int $tenantId, int $orderId, string $idempotencyKey): void;
}
