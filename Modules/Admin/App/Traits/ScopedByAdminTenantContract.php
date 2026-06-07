<?php

declare(strict_types=1);

namespace Modules\Admin\App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Modules\Admin\App\Scopes\AdminTenantContractSupervisorScope;

/**
 * Applies AdminTenantContractSupervisorScope to any model that has a direct
 * `tenant_contract_id` column (or overrides tenantContractScopeColumn()).
 */
trait ScopedByAdminTenantContract
{
    protected static function bootScopedByAdminTenantContract(): void
    {
        static::addGlobalScope(
            AdminTenantContractSupervisorScope::class,
            new AdminTenantContractSupervisorScope(static::tenantContractScopeColumn())
        );
    }

    /**
     * The column name holding the contract FK on this model's table.
     * Override in the model if the column name differs.
     */
    public static function tenantContractScopeColumn(): string
    {
        return 'tenant_contract_id';
    }

    /**
     * Bypass the admin contract scope (e.g. for internal existence checks).
     */
    public static function withoutAdminTenantContractScope(): Builder
    {
        return static::withoutGlobalScope(AdminTenantContractSupervisorScope::class);
    }
}
