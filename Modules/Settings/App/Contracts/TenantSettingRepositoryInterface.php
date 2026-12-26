<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Modules\Tenant\App\Models\TenantSetting;

interface TenantSettingRepositoryInterface
{
    public function walletSpendLimitPercent(int $tenantId, bool $lock): int;

    public function findByTenantId(int $tenantId): ?TenantSetting;

    public function createForTenant(int $tenantId, array $attributes): TenantSetting;

    public function updateForTenant(int $tenantId, array $attributes): ?TenantSetting;

    public function tenantIdsMissingSettings(): array;

    public function lockTenant(int $tenantId): bool;

    public function saveSettings(TenantSetting $setting): void;
}
