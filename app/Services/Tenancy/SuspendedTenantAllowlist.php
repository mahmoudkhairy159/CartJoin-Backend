<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

final class SuspendedTenantAllowlist
{
    /** @var list<string> */
    private const ROUTE_NAMES = [
        'tenant-api.auth.login',
        'tenant-api.auth.logout',
        'tenant-api.auth.refresh-token',
        'tenant-api.auth.get-info',
        'tenant-api.tenants.show',
        'tenant-api.tenants.suspension-state',
        'tenant-api.subscription.show',
        'tenant-api.subscription.invoices',
        'tenant-api.subscription.invoice',
        'tenant-api.subscription.plans',
        'tenant-api.subscription.cancel',
    ];

    public function contains(?string $routeName): bool
    {
        return $routeName !== null && in_array($routeName, self::ROUTE_NAMES, true);
    }

    /** @return list<string> */
    public function routeNames(): array
    {
        return self::ROUTE_NAMES;
    }
}
