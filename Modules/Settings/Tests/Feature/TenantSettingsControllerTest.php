<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\Currency\App\Models\Currency;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-032-002 (scoping), REQ-032-003 (provisioning), REQ-032-006 (cache).
 *
 * The invariant under test: the tenant surface resolves tenant_id from the
 * JWT and nothing else, so a `tenant_id` in the body cannot redirect a write
 * at another tenant.
 */
class TenantSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantAdmin $adminA;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'SET_A',
            'email' => 'set-a@example.test',
            'phone' => '+4000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'SET_B',
            'email' => 'set-b@example.test',
            'phone' => '+4000000002',
            'is_active' => 1,
        ]);

        $this->adminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => $this->createTenantRole($this->tenantA)->id,
            'name' => 'Tenant A Admin',
            'username' => 'set_tenant_a_admin',
            'email' => 'set.admin.a@example.test',
            'phone' => '+4100000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'set_platform_admin',
            'email' => 'set.platform@example.test',
            'phone' => '4200000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);
    }

    private function createTenantRole(Tenant $tenant): TenantRole
    {
        return TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);
    }

    public function test_guest_checkout_resolves_storefront_first_and_both_write_paths_keep_the_legacy_value_compatible(): void
    {
        $storefront = app(StorefrontSettingsServiceInterface::class);
        $storefront->get((int) $this->tenantA->id);
        DB::table('tenant_settings')->where('tenant_id', $this->tenantA->id)->update(['allow_guest_checkout' => 0]);

        $this->actingAs($this->adminA, 'tenant-api')->getJson('/api/tenant/v1/settings')
            ->assertOk()->assertJsonPath('data.settings.allow_guest_checkout.value', true);

        $this->putJson('/api/tenant/v1/settings', ['allow_guest_checkout' => false])->assertOk();
        $this->assertFalse($storefront->guestCheckoutPreference((int) $this->tenantA->id));
        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $this->tenantA->id, 'allow_guest_checkout' => 0]);
        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $this->tenantB->id, 'allow_guest_checkout' => 1]);

        $this->putJson('/api/tenant/v1/storefront/settings', ['guest_checkout_enabled' => true])->assertOk();
        $this->putJson('/api/tenant/v1/storefront/settings', ['guest_checkout_enabled' => true])->assertOk();
        $this->getJson('/api/tenant/v1/settings')->assertOk()->assertJsonPath('data.settings.allow_guest_checkout.value', true);
        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $this->tenantA->id, 'allow_guest_checkout' => 1]);

        $audits = AuditLog::query()->where('tenant_id', $this->tenantA->id)
            ->where('event', 'settings.revised')->orderBy('id')->get();
        $this->assertCount(2, $audits);
        $this->assertSame(['old' => true, 'new' => false], $audits[0]->properties['changes']['guest_checkout_enabled']);
        $this->assertSame(['old' => false, 'new' => true], $audits[1]->properties['changes']['guest_checkout_enabled']);
        $this->assertEquals($this->adminA->id, $audits[0]->causer_id);
        $this->assertEquals($this->adminA->id, $audits[1]->causer_id);
    }

    public function test_storefront_history_restore_is_scoped_and_advances_the_legacy_alias_revision(): void
    {
        $tenant = '/api/tenant/v1/settings';
        $storefront = '/api/tenant/v1/storefront/settings';
        $other = "/api/admin/v1/settings/tenants/{$this->tenantB->id}";

        $foreignId = $this->actingAs($this->platformAdmin, 'admin-api')->putJson($other, ['return_window_days' => 17])->assertOk()
            ->baseResponse->headers->get('X-Settings-Revision');
        $this->assertSame('1', $foreignId);
        $foreignChange = $this->getJson($other.'/history')->assertOk()->json('data.0.id');

        $this->actingAs($this->adminA, 'tenant-api')->getJson($tenant)->assertOk()->assertHeader('X-Settings-Revision', '0');
        $this->postJson($tenant."/history/{$foreignChange}/restore", [], ['X-Settings-Revision' => '0'])->assertNotFound();

        $this->putJson($storefront, ['guest_checkout_enabled' => false], ['X-Settings-Revision' => '0'])
            ->assertOk()->assertHeader('X-Settings-Revision', '1');
        $this->putJson($tenant, ['allow_guest_checkout' => true], ['X-Settings-Revision' => '0'])->assertConflict();
        $change = $this->getJson($storefront.'/history')->assertOk()->assertJsonPath('data.0.changes.guest_checkout_enabled.new', false)->json('data.0.id');
        $this->postJson($storefront."/history/{$change}/restore", [], ['X-Settings-Revision' => '1'])
            ->assertOk()->assertHeader('X-Settings-Revision', '2');
        $this->getJson($tenant)->assertOk()->assertHeader('X-Settings-Revision', '2')
            ->assertJsonPath('data.settings.allow_guest_checkout.value', true);
    }

    /**
     * REQ-032-003 — creating a Tenant auto-creates its settings row from
     * platform defaults via TenantObserver::created(), with no manual step.
     */
    public function test_new_tenant_is_auto_provisioned_with_settings(): void
    {
        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $this->tenantA->id]);
        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $this->tenantB->id]);

        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/settings');

        $response->assertOk();
        // Registry defaults come from platform_settings / the registry file.
        $response->assertJsonPath('data.settings.return_window_days.value', 14);
    }

    public function test_tenant_surface_returns_only_own_tenant(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/settings');

        $response->assertOk();
        $response->assertJsonPath('data.tenant_id', $this->tenantA->id);
    }

    public function test_settings_role_can_search_active_currency_options(): void
    {
        $role = TenantRole::create([
            'tenant_id' => $this->tenantA->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['settings.show', 'settings.manage'],
        ]);
        $this->adminA->update(['role_id' => $role->id]);
        $this->adminA->refresh();
        $active = Currency::factory()->create(['code' => 'QXA']);
        Currency::factory()->inactive()->create(['code' => 'QXB']);
        Currency::factory()->create(['code' => 'ZZA']);

        $token = Auth::guard('tenant-api')->login($this->adminA->fresh());
        Auth::forgetGuards();
        $this->getJson('/api/tenant/v1/settings/currencies?search=QX', ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $active->id)
            ->assertJsonPath('data.data.0.name', 'QXA');
        $this->getJson('/api/tenant/v1/settings/currencies?perPage=3&search=QX', ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('data.pagination.per_page', 3)->assertJsonCount(1, 'data.data');
        $this->getJson('/api/tenant/v1/settings/currencies?search[]=bad&page=0&perPage=wrong', ['Authorization' => 'Bearer '.$token])
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'page', 'per_page']);
    }

    public function test_unauthenticated_tenant_request_is_rejected(): void
    {
        $this->getJson('/api/tenant/v1/settings')->assertUnauthorized();
    }

    /**
     * REQ-032-002 / Principle I — a tenant_id in the body is ignored, never
     * honoured. Tenant B's row must be untouched.
     */
    public function test_tenant_id_in_the_body_cannot_redirect_the_write(): void
    {
        $this->actingAs($this->adminA, 'tenant-api')
            ->putJson('/api/tenant/v1/settings', [
                'tenant_id' => $this->tenantB->id,
                'return_window_days' => 21,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => $this->tenantA->id,
            'return_window_days' => 21,
        ]);
        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => $this->tenantB->id,
            'return_window_days' => 14,
        ]);
    }

    /**
     * REQ-032-006 — the toggle takes effect on the very next read.
     */
    public function test_marketplace_toggle_takes_effect_immediately(): void
    {
        $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/settings')
            ->assertJsonPath('data.settings.vendor_marketplace_enabled.value', true);

        $this->actingAs($this->adminA, 'tenant-api')
            ->putJson('/api/tenant/v1/settings', ['vendor_marketplace_enabled' => 0])
            ->assertOk();

        $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/settings')
            ->assertJsonPath('data.settings.vendor_marketplace_enabled.value', false);
    }

    public function test_unknown_key_is_rejected_with_422(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->putJson('/api/tenant/v1/settings', ['not_a_setting' => 1]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('not_a_setting', $response->json('errors'));
    }

    /**
     * A registered but admin-only key must be REFUSED, not silently dropped —
     * the caller has to learn the write did not happen.
     */
    public function test_admin_only_key_is_rejected_for_tenant_admin(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->putJson('/api/tenant/v1/settings', ['vendor_product_auto_publish' => 1]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('vendor_product_auto_publish', $response->json('errors'));

        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => $this->tenantA->id,
            'vendor_product_auto_publish' => 0,
        ]);
    }

    public function test_platform_admin_can_read_and_write_any_tenant(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson("/api/admin/v1/settings/tenants/{$this->tenantB->id}")
            ->assertOk()
            ->assertJsonPath('data.tenant_id', $this->tenantB->id);

        // Including the admin-only key a tenant admin cannot touch.
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/settings/tenants/{$this->tenantB->id}", [
                'vendor_product_auto_publish' => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => $this->tenantB->id,
            'vendor_product_auto_publish' => 1,
        ]);
    }

    public function test_admin_surface_returns_404_for_a_tenant_without_settings(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/settings/tenants/999999')
            ->assertNotFound();
    }

    /**
     * The backfill command covers tenants that predate this module.
     */
    public function test_backfill_command_creates_missing_rows(): void
    {
        TenantSetting::where('tenant_id', $this->tenantB->id)->delete();

        $this->assertDatabaseMissing('tenant_settings', ['tenant_id' => $this->tenantB->id]);

        $this->artisan('settings:backfill-tenant-settings')->assertExitCode(0);

        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $this->tenantB->id]);
    }

    public function test_a_vetoed_setting_cannot_publish_a_successful_revision(): void
    {
        TenantSetting::updating(static fn (): bool => false);
        $this->actingAs($this->adminA, 'tenant-api')
            ->putJson('/api/tenant/v1/settings', ['return_window_days' => 21])
            ->assertServerError();
        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $this->tenantA->id, 'return_window_days' => 14]);
        $this->assertFalse(AuditLog::query()->where('tenant_id', $this->tenantA->id)
            ->where('event', 'settings.revised')->exists());
    }
}
