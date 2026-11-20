<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCardOffer;
use Modules\GiftCard\App\Models\GiftCardPurchase;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardPurchaseRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return GiftCardPurchase::class;
    }

    public function offers(int $tenantId): Builder
    {
        return GiftCardOffer::query()->where('tenant_id', $tenantId);
    }
}
