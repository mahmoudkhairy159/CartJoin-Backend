<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

final class WalletCustomerScope
{
    /** Used for eager loading, where the parent account is outside the query. */
    public static function forTenant(int $tenantId): Closure
    {
        return static fn ($query) => self::restrict($query, $tenantId);
    }

    /** Used inside wallet_accounts EXISTS subqueries, including multi-store staff searches. */
    public static function matchingAccount(string $search, bool $includePhone = false): Closure
    {
        return static fn ($query) => self::restrict($query, null)
            ->where(fn ($person) => $person->whereLike('users.name', "%{$search}%")
                ->orWhereLike('users.email', "%{$search}%")
                ->when($includePhone, fn ($contact) => $contact->orWhereLike('users.phone', "%{$search}%")));
    }

    private static function restrict(Builder|Relation $query, ?int $tenantId): Builder|Relation
    {
        $predicate = $tenantId === null ? 'whereColumn' : 'where';
        $tenant = $tenantId ?? 'wallet_accounts.tenant_id';

        return $query->where(fn ($person) => $person->{$predicate}('users.tenant_id', $tenant)
            ->orWhereHas('tenantCustomers', fn ($links) => $links->{$predicate}('tenant_customers.tenant_id', $tenant)));
    }
}
