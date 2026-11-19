<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Commission\App\Models\CommissionRule;

interface CommissionRuleServiceInterface
{
    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForTenant(int $ruleId, int $tenantId): ?CommissionRule;

    public function create(int $tenantId, array $data): CommissionRule;

    /** @return list<CommissionRule> */
    public function createBulk(int $tenantId, array $rules): array;

    public function update(int $ruleId, int $tenantId, array $data): CommissionRule;

    public function activate(int $ruleId, int $tenantId): CommissionRule;

    public function deactivate(int $ruleId, int $tenantId): CommissionRule;

    public function delete(int $ruleId, int $tenantId): void;
}
