<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCard;

interface GiftCardRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function lockTenant(int $tenantId): void;

    public function createCard(int $tenantId, array $attributes): GiftCard;

    public function loadStaffReferences(GiftCard $card): GiftCard;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?GiftCard;

    public function findByDigest(int $tenantId, string $digest, bool $lock = false): ?GiftCard;
}
