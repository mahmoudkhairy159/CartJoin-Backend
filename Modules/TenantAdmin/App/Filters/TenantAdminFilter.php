<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Filters;

use EloquentFilter\ModelFilter;

class TenantAdminFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->where('name', 'LIKE', "%$search%")
                ->orWhere('phone', 'LIKE', "%$search%")
                ->orWhere('email', 'LIKE', "%$search%")
                ->orWhereHas('role', function ($query) use ($search) {
                    $query->whereTranslationLike('name', "%$search%");
                });
        });
    }

    public function tenantId($tenant)
    {
        return $this->where(function ($q) use ($tenant) {
            return $q->where('tenant_id', $tenant);
        });
    }

    public function roleId($roleId)
    {
        return $this->where(function ($q) use ($roleId) {
            return $q->where('role_id', $roleId);
        });
    }

    public function blocked($blocked)
    {
        return $this->where('blocked', $blocked);
    }

    public function isActive($value)
    {
        return $this->where('is_active', $value);
    }

    public function deletedByUser($value = true)
    {
        return $this->where(function ($q) use ($value) {
            return $q->when($value, function ($q) {
                return $q->whereNotNull('deleted_by_user_at');
            })->when(! $value, function ($q) {
                return $q->whereNull('deleted_by_user_at');
            });
        });
    }
}
