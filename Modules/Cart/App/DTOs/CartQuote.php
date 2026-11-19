<?php

declare(strict_types=1);

namespace Modules\Cart\App\DTOs;

use Modules\Coupon\App\DTOs\CouponDiscountResult;
use Modules\Coupon\App\Enums\CouponType;

final readonly class CartQuote
{
    /** @param array<int, array> $priceListSnapshots Internal price-list decisions by cart item ID. */
    public function __construct(
        public array $lines,
        public array $totals,
        public ?CouponDiscountResult $coupon,
        public string $revision,
        private array $priceListSnapshots = [],
    ) {}

    public function priceListSnapshotForItem(int $itemId): ?array
    {
        return $this->priceListSnapshots[$itemId] ?? null;
    }

    public function hasVendorAgreement(): bool
    {
        foreach ($this->priceListSnapshots as $snapshot) {
            if (isset($snapshot['vendor_agreement'])) {
                return true;
            }
        }

        return false;
    }

    public function shippingBasis(): string
    {
        return bcsub($this->totals['subtotal'], $this->totals['discount_total'], 2);
    }

    public function awaitingShipping(): bool
    {
        return $this->coupon?->eligible === true
            && $this->coupon->type === CouponType::FREE_SHIPPING
            && $this->totals['coupon_shipping_discount'] === '0.00';
    }

    public function toArray(): array
    {
        return [
            ...$this->totals,
            'coupon_reason_code' => $this->coupon?->reasonCode(),
            'coupon_message' => $this->coupon?->reason?->label(),
            'coupon_pending_shipping' => $this->awaitingShipping(),
            'revision' => $this->revision,
        ];
    }
}
