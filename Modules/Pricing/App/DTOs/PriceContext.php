<?php

declare(strict_types=1);

namespace Modules\Pricing\App\DTOs;

use Illuminate\Http\Request;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\PriceList\App\DTOs\PriceListPrice;
use Modules\PriceList\App\DTOs\ContractBuyer;

/**
 * Immutable input to the PriceResolver pipeline. Carries the resolved tenant
 * context (never trusted from the client). Only `quantity` and `coupon_code`
 * are trusted client inputs (research.md / spec REQ-017-007).
 */
final readonly class PriceContext
{
    /** @param  array<int, PriceListPrice>|null  $preloadedPriceListPrices Internal batch selections. */
    public function __construct(
        public int $tenantId,
        public ?int $userId = null,
        public ?int $vendorId = null,
        public ?int $userGroupId = null,
        public string $currency = 'USD',
        public ?string $couponCode = null,
        public int $quantity = 1,
        public ?\DateTimeInterface $evaluatedAt = null,
        public string $channel = 'web',
        public bool $guestBuyer = false,
        public ?CatalogCurrency $catalogCurrency = null,
        public ?array $preloadedPriceListPrices = null,
        public ?ContractBuyer $contractBuyer = null,
    ) {}

    /**
     * Build a context from an incoming request, stamping tenant/vendor from
     * the resolved auth context. Client-supplied tenant_id/vendor_id are
     * ignored (constitution Principle I, IV).
     */
    public static function fromRequest(
        Request $request,
        int $tenantId,
        ?int $vendorId = null,
        ?int $userId = null,
        ?int $userGroupId = null,
        string $currency = 'USD',
    ): self {
        return new self(
            tenantId: $tenantId,
            userId: $userId,
            vendorId: $vendorId,
            userGroupId: $userGroupId,
            currency: $currency,
            couponCode: $request->string('coupon_code')->toString() ?: null,
            quantity: max(1, (int) $request->integer('quantity', 1)),
            evaluatedAt: now(),
            channel: $request->string('channel', 'web')->toString(),
        );
    }

    public function evaluatedAt(): \DateTimeInterface
    {
        return $this->evaluatedAt ?? now();
    }
}
