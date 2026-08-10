<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Enums\Tenancy\Surface;
use App\Services\Tenancy\SuspendedTenantAllowlist;
use App\Services\Tenancy\TenantStatusPolicy;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class AllowlistDefaultDenyTest extends TestCase
{
    public function test_unknown_named_route_does_not_join_allowlist_implicitly(): void
    {
        $routeName = 'tenant-api.future-sensitive-route';
        $tenant = new Tenant(['is_active' => 0]);

        self::assertFalse(app(SuspendedTenantAllowlist::class)->contains($routeName));
        self::assertFalse(app(TenantStatusPolicy::class)->allows($tenant, Surface::TENANT_ADMIN, $routeName));
    }
}
