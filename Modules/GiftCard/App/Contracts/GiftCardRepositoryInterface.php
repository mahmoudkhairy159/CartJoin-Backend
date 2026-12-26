<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface GiftCardRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function lockTenant(int $tenantId): void;

    public function createCard(int $tenantId, array $attributes): GiftCard;

    public function loadStaffReferences(GiftCard $card): GiftCard;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?GiftCard;

    public function findByDigest(int $tenantId, string $digest, bool $lock = false): ?GiftCard;

    public function saveCard(GiftCard $card, array $changes): void;

    public function reload(GiftCard $card): GiftCard;

    public function lockedCard(int $tenantId, int $cardId): GiftCard;

    public function issuer(int $tenantId, int $actorId): TenantAdmin;

    public function customerExists(int $tenantId, int $userId, bool $activeOnly = false): bool;

    public function activeCurrency(int $currencyId): bool;

    public function liabilityQuery(?int $tenantId, array $statuses): Builder;

    public function tenantIds(): Collection;

    public function migrationStatus(): array;

    public function ownedCard(int $tenantId, int $userId, string $publicId): GiftCard;

    public function loadCurrency(GiftCard $card): GiftCard;
}
