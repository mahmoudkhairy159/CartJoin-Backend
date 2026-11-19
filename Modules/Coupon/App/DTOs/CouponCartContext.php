<?php

declare(strict_types=1);

namespace Modules\Coupon\App\DTOs;

/**
 * The cart-side facts a coupon is evaluated against, expressed entirely in
 * scalars so that no consumer type (Pricing's PriceContext, Cart's Cart
 * model) crosses into the Coupon module and inverts the dependency
 * direction — constitution Principle II.
 *
 * Money is carried as DECIMAL(10,2)-shaped strings, never floats: every
 * arithmetic step downstream is bcmath.
 */
final readonly class CouponCartContext
{
    /**
     * @param  int[]  $productIds  Distinct product ids present in the cart
     * @param  int[]  $categoryIds  Distinct category ids of those products
     */
    public function __construct(
        public int $tenantId,
        public ?int $userId,
        public string $subtotal,
        public string $shippingTotal = '0.00',
        public array $productIds = [],
        public array $categoryIds = [],
        /**
         * True when an earlier discount (flash sale, promotion, another
         * coupon) already applied. Drives the NOT_STACKABLE verdict.
         */
        public bool $hasExistingDiscount = false,
        public ?\DateTimeInterface $evaluatedAt = null,
        /** @var array<int, array{product_id: int, category_ids: int[], amount: string, shipping: string, allows_merchandise_discount: bool}>|null */
        public ?array $lines = null,
        public bool $awaitingShipping = false,
        public bool $promotionSuppressesCoupon = false,
        public array $placedOrderIds = [],
    ) {}

    /** @param int[] $orderIds IDs written by the current checkout transaction. */
    public function withPlacedOrders(array $orderIds): self
    {
        return new self(
            $this->tenantId, $this->userId, $this->subtotal, $this->shippingTotal,
            $this->productIds, $this->categoryIds, $this->hasExistingDiscount, $this->evaluatedAt,
            $this->lines, $this->awaitingShipping, $this->promotionSuppressesCoupon, $orderIds,
        );
    }

    public function evaluatedAt(): \DateTimeInterface
    {
        return $this->evaluatedAt ?? now();
    }
}
