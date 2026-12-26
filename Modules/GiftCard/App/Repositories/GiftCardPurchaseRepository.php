<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardOffer;
use Modules\GiftCard\App\Models\GiftCardPurchase;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardPurchaseRepository extends TenantScopedRepository implements GiftCardPurchaseRepositoryInterface
{
    public function model(): string
    {
        return GiftCardPurchase::class;
    }

    public function offers(int $tenantId): Builder
    {
        return GiftCardOffer::query()->where('tenant_id', $tenantId);
    }

    public function createPurchase(int $tenantId, array $attributes): GiftCardPurchase
    {
        return $this->model->newQuery()->create(['tenant_id' => $tenantId] + $attributes);
    }

    public function latestChargebackReview(int $tenantId, int $purchaseId): ?object
    {
        return DB::table('gift_card_purchase_reversals')->where('tenant_id', $tenantId)
            ->where('gift_card_purchase_id', $purchaseId)->where('kind', 'chargeback-review')->latest('id')->first();
    }

    public function hasReversal(int $tenantId, string $sourceKey): bool
    {
        return DB::table('gift_card_purchase_reversals')->where('tenant_id', $tenantId)
            ->where('source_key', $sourceKey)->exists();
    }

    public function recordReversal(GiftCardPurchase $purchase, string $sourceKey, array $attributes): bool
    {
        return DB::table('gift_card_purchase_reversals')->insertOrIgnore([
            'tenant_id' => $purchase->tenant_id, 'gift_card_purchase_id' => $purchase->id, 'source_key' => $sourceKey,
            'created_at' => now(), 'updated_at' => now(),
        ] + $attributes) === 1;
    }
}
