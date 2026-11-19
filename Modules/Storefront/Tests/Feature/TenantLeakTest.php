<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * Constitution Principle I — `tenant_id` never appears in any Storefront
 * response, on any surface, and cross-tenant/unresolvable-tenant access
 * returns 404 with body parity (anti-enumeration).
 */
class TenantLeakTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_settings_response_has_no_tenant_id_key(): void
    {
        $tenant = $this->createTenant('LEAK_A');

        $response = $this->withHeader('X-Tenant-Id', (string) $tenant->id)
            ->getJson('/api/user/v1/storefront/settings');

        $response->assertOk();
        $flat = json_encode($response->json());
        $this->assertStringNotContainsString('"tenant_id"', $flat, 'tenant_id must never appear in a public payload.');
    }

    public function test_guests_can_check_purchase_availability_for_the_resolved_store(): void
    {
        $open = $this->createTenant('LEAK_OPEN');
        $paused = $this->createTenant('LEAK_PAUSED');
        $entitlements = $this->mock(EntitlementServiceInterface::class);
        $entitlements->shouldReceive('canStartSales')->with((int) $open->id)->once()->andReturnTrue();
        $entitlements->shouldReceive('canStartSales')->with((int) $paused->id)->once()->andReturnFalse();

        $path = '/api/user/v1/storefront/purchase-availability';
        $this->getJson($path)->assertNotFound();
        $this->getJson($path, ['X-Tenant-ID' => (string) $open->id])
            ->assertOk()->assertJsonPath('data', ['new_purchases_available' => true]);
        $response = $this->getJson($path, ['X-Tenant-ID' => (string) $paused->id])
            ->assertOk()->assertJsonPath('data', ['new_purchases_available' => false]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control', ''));
    }

    public function test_tenant_settings_response_has_no_tenant_id_key(): void
    {
        $tenant = $this->createTenant('LEAK_B');
        $tenantAdmin = $this->tenantAdmin($tenant);

        $response = $this->actingAs($tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/storefront/settings');

        $response->assertOk();
        $this->assertStringNotContainsString('tenant_id', json_encode($response->json('data')));
    }

    public function test_unresolvable_tenant_returns_404(): void
    {
        $this->getJson('/api/user/v1/storefront/settings')
            ->assertStatus(404);
    }

    public function test_nonexistent_tenant_header_returns_404(): void
    {
        $this->withHeader('X-Tenant-Id', '99999999')
            ->getJson('/api/user/v1/storefront/settings')
            ->assertStatus(404);
    }

    public function test_admin_settings_uses_tenant_id_query_not_in_body(): void
    {
        $tenant = $this->createTenant('LEAK_C');
        $platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'leak_platform',
            'email' => 'leak.platform@example.test',
            'phone' => '5100000003',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $response = $this->actingAs($platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/storefront/settings?tenant_id='.$tenant->id);

        $response->assertOk();
        $this->assertStringNotContainsString('tenant_id', json_encode($response->json('data')));
    }

    public function test_admin_settings_without_tenant_id_query_is_422(): void
    {
        $platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'leak_platform2',
            'email' => 'leak.platform2@example.test',
            'phone' => '5100000004',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->actingAs($platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/storefront/settings')
            ->assertStatus(422);
    }

    private function createTenant(string $code): Tenant
    {
        return Tenant::create([
            'code' => $code,
            'email' => strtolower($code).'@example.test',
            'phone' => '+966500000000',
            'is_active' => 1,
        ]);
    }

    private function tenantAdmin(Tenant $tenant): TenantAdmin
    {
        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $tenant->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant Admin',
            'username' => strtolower($tenant->code.'_admin'),
            'email' => strtolower($tenant->code).'.admin@example.test',
            'phone' => '+966511111111',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }
}
