<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardRepository extends TenantScopedRepository implements GiftCardRepositoryInterface
{
    public function model(): string
    {
        return GiftCard::class;
    }

    public function loadStaffReferences(GiftCard $card): GiftCard
    {
        return $card->loadMissing(['owner:id,name', 'currency:id,code']);
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?GiftCard
    {
        $q = $this->queryForTenant($tenantId)->where('public_id', $publicId)->whereNull('legacy_quarantined_at');

        return ($lock ? $q->lockForUpdate() : $q)->first();
    }

    public function findByDigest(int $tenantId, string $digest, bool $lock = false): ?GiftCard
    {
        $q = $this->queryForTenant($tenantId)->where('code_digest', $digest)->whereNull('legacy_quarantined_at');

        return ($lock ? $q->lockForUpdate() : $q)->first();
    }
}
