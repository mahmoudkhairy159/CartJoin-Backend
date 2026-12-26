<?php

declare(strict_types=1);

namespace Modules\User\App\Filters;

use App\Support\ListDateRange;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use EloquentFilter\ModelFilter;

class UserFilter extends ModelFilter
{
    private function relationshipTenantId(): ?int
    {
        $context = app(TenantContextInterface::class);
        if ($context->surface() === Surface::TENANT_ADMIN) {
            return $context->id();
        }
        $tenantId = $this->input('customerTenantId');

        return $tenantId !== null ? (int) $tenantId : null;
    }

    /**
     * Search across multiple fields
     */
    public function search($search)
    {
        $tenantId = $this->relationshipTenantId();

        return $this->where(function ($q) use ($search, $tenantId) {
            return $q->whereLike('email', "%$search%")
                ->orWhereLike('name', "%$search%")
                ->orWhereLike('username', "%$search%")
                ->orWhereLike('phone', "%$search%")
                ->orWhereHas('addresses', function ($q) use ($search, $tenantId) {
                    $q->when($tenantId !== null, fn ($addresses) => $addresses->where('user_addresses.tenant_id', $tenantId))
                        ->whereLike('address', "%$search%");
                })
                ->when($tenantId === null && app(TenantContextInterface::class)->surface() !== Surface::TENANT_ADMIN, fn ($q) => $q->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereTranslationLike('slug', "%$search%")
                        ->orWhereLike('code', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
                }));
        });
    }

    public function pickerName(string $value)
    {
        return $this->where(function ($query) use ($value) {
            $query->whereLike('name', '%'.$value.'%');
            if (ctype_digit($value)) {
                $query->orWhere('id', $value);
            }
        });
    }

    public function registeredCustomer($value)
    {
        return $this->where('is_guest', 0);
    }

    /**
     * Filter by is_active (active/inactive)
     */
    public function isActive($value)
    {
        if ($tenantId = $this->relationshipTenantId()) {
            return $this->whereHas('tenantCustomers', fn ($q) => $q->where('tenant_id', $tenantId)->where('is_active', $value));
        }

        return $this->where('is_active', $value);
    }

    /**
     * Filter by blocked status
     */
    public function blocked($blocked)
    {
        if ($tenantId = $this->relationshipTenantId()) {
            return $this->whereHas('tenantCustomers', fn ($q) => $q->where('tenant_id', $tenantId)->where('blocked', $blocked));
        }

        return $this->where('blocked', $blocked);
    }

    /**
     * Filter by tenant ID
     */
    public function customerTenantId($tenantId)
    {
        return $this->whereHas('tenantCustomers', fn ($q) => $q->where('tenant_customers.tenant_id', $tenantId));
    }

    public function tenantId($tenantId)
    {
        return $this->where('tenant_id', $tenantId);
    }

    /**
     * Filter by membership of a user group (user_group_members pivot).
     */
    public function userGroupId($userGroupId)
    {
        return $this->whereHas('userGroups', function ($q) use ($userGroupId) {
            $q->where('user_groups.id', $userGroupId);
        });
    }

    /**
     * Filter by verification status
     */
    public function verified($verified)
    {
        if ($verified) {
            return $this->whereNotNull('verified_at');
        }

        return $this->whereNull('verified_at');
    }

    /**
     * Filter by creation date range
     */
    public function createdBetween($dates)
    {
        if (($tenantId = $this->relationshipTenantId()) && is_array($dates) && count($dates) === 2) {
            return $this->whereHas('tenantCustomers', static function ($query) use ($tenantId, $dates) {
                ListDateRange::apply($query->where('tenant_id', $tenantId), $dates);
            });
        }

        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }

    /**
     * Filter by the admin that created the user (created_by_id morph column).
     */
    public function createdBy($adminId)
    {
        return $this->where('created_by_id', $adminId);
    }

    /**
     * Filter by the admin that last updated the user (updated_by_id morph column).
     */
    public function updatedBy($adminId)
    {
        return $this->where('updated_by_id', $adminId);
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
