<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

interface MerchantOfferEvidenceInterface
{
    public function created(Product $product): void;

    public function updated(Product $product): void;

    public function variantSaved(ProductVariant $variant, bool $created): void;

    public function consider(Product $product, bool $causalMutation = true): void;

    /** @return array{next:int,more:bool} */
    public function reconcilePage(int $tenantId, int $afterId = 0): array;

    public function queueRechecks(): int;
}
