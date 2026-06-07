<?php

declare(strict_types=1);

namespace Modules\Admin\App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Services\AdminTenantContractAccessService;

/**
 * Global scope for models that reach `tenant_contract_id` through a parent relation.
 *
 * Usage: boot via ScopedByAdminTenantContractRelation trait.
 */
class AdminTenantContractSupervisorRelationScope implements Scope
{
    public function __construct(
        private readonly string $relationName,
        private readonly string $tenantContractColumn = 'tenant_contract_id',
    ) {}

    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::guard('admin-api')->check()) {
            return;
        }

        /** @var AdminTenantContractAccessService $service */
        $service = app(AdminTenantContractAccessService::class);

        if ($service->canControlAnyContract()) {
            return;
        }

        $tenantContractColumn = $this->tenantContractColumn;

        $builder->whereHas(
            $this->relationName,
            fn (Builder $query) => $service->scopeQueryToSupervisedContracts(
                $query,
                $query->getModel()->qualifyColumn($tenantContractColumn)
            )
        );
    }
}
