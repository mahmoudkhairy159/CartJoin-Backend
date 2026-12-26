<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\TenantCustomer;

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
        $record = new GiftCard(['tenant_id' => $tenantId] + $attributes);
        $this->persist($record);

        return $record;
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

    public function saveCard(GiftCard $card, array $changes): void
    {
        $this->persist($card->forceFill($changes));
    }

    public function reload(GiftCard $card): GiftCard
    {
        return $this->queryForTenant((int) $card->tenant_id)->findOrFail($card->id);
    }

    public function lockedCard(int $tenantId, int $cardId): GiftCard
    {
        return $this->queryForTenant($tenantId)->whereKey($cardId)->lockForUpdate()->firstOrFail();
    }

    public function issuer(int $tenantId, int $actorId): TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->findOrFail($actorId);
    }

    public function customerExists(int $tenantId, int $userId, bool $activeOnly = false): bool
    {
        return TenantCustomer::query()->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->when($activeOnly, fn ($query) => $query->where('is_active', 1)->where('blocked', 0))->exists();
    }

    public function activeCurrency(int $currencyId): bool
    {
        return Currency::query()->whereKey($currencyId)->where('is_active', 1)->exists();
    }

    public function liabilityQuery(?int $tenantId, array $statuses): Builder
    {
        return GiftCard::query()->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->whereNull('legacy_quarantined_at')->whereIn('lifecycle_status', $statuses);
    }

    public function tenantIds(): Collection
    {
        return GiftCard::query()->distinct()->pluck('tenant_id');
    }

    public function migrationStatus(): array
    {
        return [
            'quarantined_cards' => GiftCard::query()->whereNotNull('legacy_quarantined_at')->count(),
            'raw_code_fields_pending_cleanup' => Schema::hasColumn('gift_cards', 'code'),
        ];
    }

    public function ownedCard(int $tenantId, int $userId, string $publicId): GiftCard
    {
        return $this->queryForTenant($tenantId)->where('owner_user_id', $userId)
            ->where('public_id', $publicId)->whereNull('legacy_quarantined_at')
            ->with([
                'currency:id,code',
                'transactions' => fn ($query) => $query->where('tenant_id', $tenantId),
            ])->firstOrFail();
    }

    public function loadCurrency(GiftCard $card): GiftCard
    {
        return $card->load('currency:id,code');
    }
}
