<?php

declare(strict_types=1);

namespace Modules\Coupon\App\DTOs;

use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Enums\CouponType;

/**
 * The complete verdict of one resolveForCart() call: either an eligible
 * coupon with its computed discount, or an ineligible one with the specific
 * reason (spec 042 Clarifications — never a generic "not applicable").
 *
 * `discountAmount` applies to the goods subtotal; `shippingDiscountAmount`
 * applies to the shipping line only, which is how a free-shipping coupon
 * zeroes shipping without touching the product subtotal (REQ-042-003).
 * Both are decimal strings.
 */
final readonly class CouponDiscountResult
{
    private function __construct(
        public bool $eligible,
        public string $discountAmount,
        public string $shippingDiscountAmount,
        public ?CouponRejectionReason $reason,
        public ?int $couponId,
        public ?string $code,
        public ?CouponType $type,
        public bool $isStackable,
        public ?array $eligibleLineIds = null,
    ) {}

    public static function eligible(
        int $couponId,
        string $code,
        CouponType $type,
        string $discountAmount,
        string $shippingDiscountAmount = '0.00',
        bool $isStackable = true,
        ?array $eligibleLineIds = null,
    ): self {
        return new self(
            eligible: true,
            discountAmount: $discountAmount,
            shippingDiscountAmount: $shippingDiscountAmount,
            reason: null,
            couponId: $couponId,
            code: $code,
            type: $type,
            isStackable: $isStackable,
            eligibleLineIds: $eligibleLineIds,
        );
    }

    /**
     * A refusal. The coupon identity is echoed back when it is known, so the
     * caller can log/report which code was refused; it is null for
     * NOT_FOUND, where no coupon row was matched at all.
     */
    public static function rejected(
        CouponRejectionReason $reason,
        ?int $couponId = null,
        ?string $code = null,
        ?CouponType $type = null,
        bool $isStackable = true,
    ): self {
        return new self(
            eligible: false,
            discountAmount: '0.00',
            shippingDiscountAmount: '0.00',
            reason: $reason,
            couponId: $couponId,
            code: $code,
            type: $type,
            isStackable: $isStackable,
        );
    }

    public function reasonCode(): ?string
    {
        return $this->reason?->value;
    }

    /**
     * Total money taken off the order (goods + shipping).
     */
    public function totalDiscountAmount(): string
    {
        return bcadd($this->discountAmount, $this->shippingDiscountAmount, 2);
    }

    public function toArray(): array
    {
        return [
            'eligible' => $this->eligible,
            'coupon_id' => $this->couponId,
            'code' => $this->code,
            'type' => $this->type?->value,
            'discount_amount' => $this->discountAmount,
            'shipping_discount_amount' => $this->shippingDiscountAmount,
            'total_discount_amount' => $this->totalDiscountAmount(),
            'is_stackable' => $this->isStackable,
            'reason_code' => $this->reasonCode(),
            'reason' => $this->reason?->label(),
        ];
    }
}
