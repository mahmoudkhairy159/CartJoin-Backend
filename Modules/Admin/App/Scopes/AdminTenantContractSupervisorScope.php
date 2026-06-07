<?php

declare(strict_types=1);

namespace Modules\Admin\App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Services\AdminTenantContractAccessService;

/**
 * Global scope for models that have a direct `tenant_contract_id` column.
 * Restricts read queries to rows within the authenticated admin's supervised contracts.
 */
class AdminTenantContractSupervisorScope implements Scope
{
    public function __construct(private readonly string $tenantContractColumn = 'tenant_contract_id') {}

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

        $qualifiedColumn = $model->getTable().'.'.$this->tenantContractColumn;
        $service->scopeQueryToSupervisedContracts($builder, $qualifiedColumn);
    }
}
