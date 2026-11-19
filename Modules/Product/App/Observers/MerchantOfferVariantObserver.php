<?php

declare(strict_types=1);

namespace Modules\Product\App\Observers;

use Modules\Product\App\Contracts\MerchantOfferEvidenceInterface;
use Modules\Product\App\Models\ProductVariant;

final readonly class MerchantOfferVariantObserver
{
    public function __construct(private MerchantOfferEvidenceInterface $evidence) {}

    public function created(ProductVariant $variant): void
    {
        $this->evidence->variantSaved($variant, true);
    }

    public function updated(ProductVariant $variant): void
    {
        $this->evidence->variantSaved($variant, false);
    }
}
