<?php

declare(strict_types=1);

namespace Modules\Admin\App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Modules\Admin\App\Scopes\AdminTenantContractSupervisorRelationScope;

/**
 * Applies AdminTenantContractSupervisorRelationScope to models that reach
 * `tenant_contract_id` through a parent relation.
 *
 * The model using this trait MUST implement:
 *
 *   public static function adminTenantContractScopeRelation(): string
 *
 * And MAY override:
 *
 *   public static function adminTenantContractScopeRelationColumn(): string
 */
trait ScopedByAdminTenantContractRelation
{
    protected static function bootScopedByAdminTenantContractRelation(): void
    {
        static::addGlobalScope(
            AdminTenantContractSupervisorRelationScope::class,
            new AdminTenantContractSupervisorRelationScope(
                static::adminTenantContractScopeRelation(),
                static::adminTenantContractScopeRelationColumn(),
            )
        );
    }

    /**
     * Must return a valid relationship method name defined on the model.
     */
    abstract public static function adminTenantContractScopeRelation(): string;

    public static function adminTenantContractScopeRelationColumn(): string
    {
        return 'tenant_contract_id';
    }

    public static function withoutAdminTenantContractRelationScope(): Builder
    {
        return static::withoutGlobalScope(AdminTenantContractSupervisorRelationScope::class);
    }
}
