<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Queries;

use Closure;

final class LoyaltyRelations
{
    public static function tenant(int $tenantId): Closure
    {
        return static fn ($query) => $query->where('tenant_id', $tenantId);
    }

    /** Historical owners and centrally registered customers linked to this store. */
    public static function customer(int $tenantId, bool $forDelivery = false): Closure
    {
        return static function ($query) use ($tenantId, $forDelivery) {
            $query->where(fn ($user) => $user->where('users.tenant_id', $tenantId)
                ->orWhereHas('tenantCustomers', fn ($link) => $link->where('tenant_customers.tenant_id', $tenantId)));
            if ($forDelivery) {
                $query->where('users.is_active', 1)->where('users.blocked', 0)->where('users.is_guest', 0)
                    ->whereNull('users.deleted_by_user_at')
                    ->whereDoesntHave('tenantCustomers', fn ($link) => $link->where('tenant_customers.tenant_id', $tenantId)
                        ->where(fn ($state) => $state->where('blocked', 1)->orWhere('is_active', 0)));
            }

            return $query;
        };
    }
}
