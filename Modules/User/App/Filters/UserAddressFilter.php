<?php

declare(strict_types=1);

namespace Modules\User\App\Filters;

use EloquentFilter\ModelFilter;

class UserAddressFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('label', "%$search%")
                ->orWhereLike('phone', "%$search%")
                ->orWhereLike('address', "%$search%")
                ->orWhereLike('postal_code', "%$search%")
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    /**
     * Scope every query to the owning user. The controller always force-applies
     * this filter so an address can never leak across customers (Constitution
     * Principle I — owner isolation, foreign address → 404).
     */
    public function userId($userId)
    {
        return $this->where('user_id', $userId);
    }

    /**
     * Filter by address type (UserAddressType enum value).
     */
    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }
}
