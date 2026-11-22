<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Tenant\App\Enums\CommerceMode;

interface CommercePolicyInterface
{
    public function mode(int $tenantId): CommerceMode;

    public function lockMode(int $tenantId): CommerceMode;

    public function canSellVendor(int $tenantId, int $vendorId): bool;

    public function storefrontOpen(int $tenantId): bool;

    public function assertModeChange(int $tenantId, bool $marketplace): void;

    public function downgradeBlockers(int $tenantId): array;

    public function scopePublicOffers(Builder $query): Builder;
}
