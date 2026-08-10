<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Services\Tenancy\SuspendedTenantAllowlist;
use App\Services\Tenancy\TenantStatusPolicy;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantController;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class SuspendedTenantAllowlistTest extends TestCase
{
    public function test_suspension_is_default_deny_except_named_tenant_remediation_routes(): void
    {
        $tenant = new Tenant(['is_active' => 0]);
        $policy = app(TenantStatusPolicy::class);
        $allowlist = app(SuspendedTenantAllowlist::class);

        self::assertFalse($policy->allows($tenant, Surface::STOREFRONT_PUBLIC));
        self::assertFalse($policy->allows($tenant, Surface::CUSTOMER));
        self::assertFalse($policy->allows($tenant, Surface::VENDOR_ADMIN));
        self::assertFalse($policy->allows($tenant, Surface::TENANT_ADMIN, 'tenant-api.new-route'));

        foreach ($allowlist->routeNames() as $routeName) {
            self::assertTrue(str_starts_with($routeName, 'tenant-api.'));
            self::assertTrue($policy->allows($tenant, Surface::TENANT_ADMIN, $routeName));
        }

        self::assertTrue($policy->allows($tenant, Surface::PLATFORM_ADMIN));
    }

    public function test_suspension_state_response_explains_status_and_reactivation_path(): void
    {
        $tenant = new Tenant(['is_active' => 0]);
        $context = $this->mock(TenantContextInterface::class);
        $context->shouldReceive('tenant')->once()->andReturn($tenant);

        $controller = new TenantController(
            $this->mock(TenantServiceInterface::class),
            $context,
        );

        $response = $controller->suspensionState();
        $payload = $response->getData(true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('suspended', $payload['data']['status']);
        self::assertStringContainsString('suspended', $payload['data']['reason']);
        self::assertStringContainsString('reactivation', $payload['data']['remediation']);
    }
}
