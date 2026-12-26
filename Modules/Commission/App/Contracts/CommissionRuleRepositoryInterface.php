<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Vendor\App\Models\TenantVendor;

interface CommissionRuleRepositoryInterface
{
    public function activeCandidates(
        int $tenantId,
        ?int $vendorId,
        ?int $productId,
        ?int $categoryId,
        ?int $currencyId = null,
        ?DateTimeInterface $asOf = null,
    ): Collection;

    public function lockTenantForWrites(int $tenantId): void;

    public function activeConflict(int $tenantId, array $attributes, ?int $exceptId, ?DateTimeInterface $startsAt): ?int;

    public function isReferencedByCommission(int $tenantId, int $ruleId): bool;

    public function findForTenant(int $ruleId, int $tenantId): ?CommissionRule;

    public function listForTenant(int $tenantId, array $filters, int $perPage): LengthAwarePaginator;

    public function createRule(int $tenantId, ?int $replacesId, array $terms): CommissionRule;

    public function updateRule(CommissionRule $rule, array $terms): void;

    public function reload(CommissionRule $rule): CommissionRule;

    public function deleteRule(CommissionRule $rule): void;

    public function currencyExists(int $currencyId): bool;

    public function vendorLinked(int $tenantId, int $vendorId): bool;

    public function ownsProduct(int $tenantId, int $productId): bool;

    public function ownsCategory(int $tenantId, int $categoryId): bool;

    public function approvedContract(int $tenantId, int $vendorId): ?TenantVendor;
}
