<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;
use Modules\Tenant\App\Models\Tenant;

final class GiftCardRepository extends TenantScopedRepository implements GiftCardRepositoryInterface
{
    public function model(): string
    {
        return GiftCard::class;
    }

    public function lockTenant(int $tenantId): void
    {
        if (DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']) === null) {
            throw (new ModelNotFoundException)->setModel(Tenant::class, [$tenantId]);
        }
    }

    public function createCard(int $tenantId, array $attributes): GiftCard
    {
        return $this->model->newQuery()->create(['tenant_id' => $tenantId] + $attributes);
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
