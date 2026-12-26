<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;

interface SettlementCurrencyRepositoryInterface
{
    public function existsForId(int $currencyId): bool;

    public function retire(TenantVendorSettlementSetting $setting): void;

    public function windDownTerms(TenantVendorSettlementSetting $setting, int $currencyId): ?array;
}
