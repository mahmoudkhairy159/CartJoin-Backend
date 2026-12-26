<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Modules\Storefront\App\Models\StorefrontSettings;

interface StorefrontSettingsRepositoryInterface
{
    public function findByTenantId(int $tenantId): ?StorefrontSettings;

    public function legacyGuestCheckoutDefault(int $tenantId): int;

    public function mirrorGuestCheckoutToLegacy(int $tenantId, int $enabled): bool;

    public function lockTenant(int $tenantId): void;

    public function createForTenant(int $tenantId, array $attributes = []): StorefrontSettings;

    public function updateForTenant(int $tenantId, array $attributes): ?StorefrontSettings;
}
