<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface CommercePolicyRepositoryInterface
{
    public function marketplaceEnabled(int $tenantId): bool;

    public function vendorApproved(int $tenantId, int $vendorId): bool;

    public function storefrontOpen(int $tenantId): bool;

    public function lockTenant(int $tenantId): void;

    public function downgradeBlockers(int $tenantId): array;

    public function scopePublicOffers(Builder $query): Builder;
}
