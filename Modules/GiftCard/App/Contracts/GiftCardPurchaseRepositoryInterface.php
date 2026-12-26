<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCardPurchase;

interface GiftCardPurchaseRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function offers(int $tenantId): Builder;

    public function createPurchase(int $tenantId, array $attributes): GiftCardPurchase;

    public function latestChargebackReview(int $tenantId, int $purchaseId): ?object;

    public function hasReversal(int $tenantId, string $sourceKey): bool;

    public function recordReversal(GiftCardPurchase $purchase, string $sourceKey, array $attributes): bool;
}
