<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Filters;

use EloquentFilter\ModelFilter;

class TenantRoleFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->whereHas('translations', function ($q) use ($search) {
            $q->where('name', 'LIKE', "%$search%");
        });
    }

    /**
     * REQ-028-002: scope role lists/dropdowns to the acting tenant. The merged
     * `tenant_id` request input is finally consumed here (previously merged but
     * ignored, so every tenant saw every other tenant's role catalog).
     */
    public function tenantId($tenantId)
    {
        return $this->where('tenant_id', $tenantId);
    }
}
