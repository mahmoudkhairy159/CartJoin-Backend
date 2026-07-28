<?php

declare(strict_types=1);

namespace Modules\User\App\Filters;

use EloquentFilter\ModelFilter;

class UserAddressFilter extends ModelFilter
{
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
}
