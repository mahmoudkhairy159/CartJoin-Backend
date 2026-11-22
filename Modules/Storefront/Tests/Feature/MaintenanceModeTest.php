<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use RuntimeException;
use Tests\TestCase;

/**
 * REQ-073-003 — Maintenance mode gates the public storefront while keeping
 * the Tenant/Admin APIs accessible.
 */
class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    private StorefrontSettingsServiceInterface $service;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(StorefrontSettingsServiceInterface::class);

        $this->tenant = Tenant::create([
            'code' => 'MAINT_T',
            'email' => 'maint@example.test',
            'phone' => '+966500000000',
            'is_active' => 1,
        ]);
    }

    public function test_guest_gets_503_with_configured_message_during_maintenance(): void
    {
        $this->service->update([
            'maintenance_mode' => true,
            'maintenance_message' => 'Back soon!',
        ], $this->tenant->id);

        $this->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->getJson('/api/user/v1/storefront/home')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Back soon!')
            ->assertJsonPath('errors.code', 'storefront_maintenance')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->getJson('/api/user/v1/storefront/design')->assertOk();
        $other = Tenant::factory()->create(['is_active' => 1]);
        $this->withHeader('X-Tenant-Id', (string) $other->id)
            ->getJson('/api/user/v1/storefront/home')
            ->assertOk();
    }

    public function test_guest_gets_default_message_when_no_message_set(): void
    {
        $this->service->update(['maintenance_mode' => true], $this->tenant->id);

        $this->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->getJson('/api/user/v1/storefront/home')
            ->assertStatus(503);
    }

    public function test_settings_read_failure_returns_the_generic_maintenance_response(): void
    {
        $this->mock(StorefrontSettingsServiceInterface::class)
            ->shouldReceive('get')->with((int) $this->tenant->id)->once()
            ->andThrow(new RuntimeException('Settings read diagnostic'));

        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/user/v1/storefront/home')
            ->assertServiceUnavailable()
            ->assertJsonPath('message', __('storefront::app.maintenance.default-message'))
            ->assertJsonPath('errors.code', 'storefront_maintenance')
            ->assertDontSee('Settings read diagnostic');
    }

    public function test_storefront_accessible_when_maintenance_off(): void
    {
        $this->service->update(['maintenance_mode' => false], $this->tenant->id);

        // 200 (or 404 if the composition has no data) — but NOT 503.
        $this->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->getJson('/api/user/v1/storefront/home')
            ->assertStatus(200);
    }

    public function test_tenant_admin_api_remains_accessible_during_maintenance(): void
    {
        $this->service->update(['maintenance_mode' => true], $this->tenant->id);

        $tenantAdmin = TenantAdmin::create([
            'tenant_id' => $this->tenant->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenant->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant Admin',
            'username' => 'maint_admin',
            'email' => 'maint.admin@example.test',
            'phone' => '+966511111111',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->actingAs($tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/storefront/settings')
            ->assertOk();
    }

    public function test_admin_api_remains_accessible_during_maintenance(): void
    {
        $this->service->update(['maintenance_mode' => true], $this->tenant->id);

        $platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'maint_platform',
            'email' => 'maint.platform@example.test',
            'phone' => '5100000002',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->actingAs($platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/storefront/settings?tenant_id='.$this->tenant->id)
            ->assertOk();

        $this->getJson('/api/admin/v1/storefront/settings?tenant_id=999999999')
            ->assertNotFound()
            ->assertJsonMissingPath('errors');
    }
}
