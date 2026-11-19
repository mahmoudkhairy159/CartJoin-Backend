<?php

declare(strict_types=1);

namespace Modules\PriceList\App\DTOs;

/**
 * A price-list override resolved for one variant in one tenant/currency/user-group
 * context. Mirrors Modules\FlashSale\App\DTOs\FlashSalePrice.
 *
 * `price` is a string, not a float: money is DECIMAL(10,2) end to end and the
 * consuming Pricing stage feeds it straight into bcmath-backed Money arithmetic.
 */
readonly class PriceListPrice
{
    public const LATEST_LIST = 'latest_list';

    public const ELIGIBLE_ITEM_PRIORITY = 'eligible_item_priority';

    public function __construct(
        public ?string $price,
        public int $priceListId,
        public ?int $priceListItemId = null,
        public ?int $priceListRevision = null,
        public ?string $selectionRule = null,
        public ?int $versionId = null,
        public ?int $minimumQuantity = null,
        public ?string $percentageAdjustment = null,
        public ?array $vendorAgreement = null,
    ) {}

    public function withVendorAgreement(array $agreement): self
    {
        return new self($this->price, $this->priceListId, $this->priceListItemId, $this->priceListRevision,
            $this->selectionRule, $this->versionId, $this->minimumQuantity, $this->percentageAdjustment, $agreement);
    }
}
