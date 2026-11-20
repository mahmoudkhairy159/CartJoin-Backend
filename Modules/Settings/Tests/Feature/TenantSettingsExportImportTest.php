<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Services\TenantSettingService;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-032-009 — settings export/import for tenant onboarding.
 *
 * The invariants worth pinning: an export payload carries no tenant identity
 * (so it is safe to replay elsewhere), an import validates exactly like a
 * normal write, and import stays off the tenant surface so it cannot be used
 * to sidestep the `tenant_writable` whitelist.
 */
class TenantSettingsExportImportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $source;

    private Tenant $target;

    private Admin $admin;

    private TenantAdmin $tenantAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = Tenant::create([
            'code' => 'EXP_SRC',
            'email' => 'exp-src@example.test',
            'phone' => '+7000000001',
            'is_active' => 1,
        ]);

        $this->target = Tenant::create([
            'code' => 'EXP_TGT',
            'email' => 'exp-tgt@example.test',
            'phone' => '+7000000002',
            'is_active' => 1,
        ]);

        $this->admin = Admin::create([
            'name' => 'Export Admin',
            'username' => 'export_admin',
            'email' => 'export@example.test',
            'phone' => '7100000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->tenantAdmin = TenantAdmin::create([
            'tenant_id' => $this->source->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->source->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Source Tenant Admin',
            'username' => 'exp_src_admin',
            'email' => 'exp.src.admin@example.test',
            'phone' => '+7200000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        // Give the source tenant a distinctive configuration to move around.
        TenantSetting::where('tenant_id', $this->source->id)->update([
            'return_window_days' => 30,
            'allow_guest_checkout' => 0,
            'vendor_marketplace_enabled' => 0,
            'vendor_product_auto_publish' => 1,
        ]);
    }

    public function test_admin_can_export_a_tenants_settings(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/settings/tenants/{$this->source->id}/export");

        $response->assertOk();
        $response->assertJsonPath('data.version', TenantSettingService::EXPORT_VERSION);
        $response->assertJsonPath('data.source_tenant_id', $this->source->id);
        $response->assertJsonPath('data.settings.return_window_days', 30);
        $response->assertJsonPath('data.settings.allow_guest_checkout', false);
    }

    /**
     * The payload must be replayable against another tenant, so it may not
     * carry identity, audit or DERIVED columns — `timezone` and `tax_rate`
     * belong to the receiving tenant's own country and tax rows, so copying
     * them across would plant a value the observers immediately contradict.
     */
    public function test_export_payload_carries_no_identity_or_derived_columns(): void
    {
        $settings = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/settings/tenants/{$this->source->id}/export")
            ->json('data.settings');

        foreach (['id', 'tenant_id', 'timezone', 'tax_rate', 'created_at', 'updated_at', 'created_by_id', 'created_by_type'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $settings);
        }
    }

    public function test_export_returns_404_for_a_tenant_without_settings(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/settings/tenants/999999/export')
            ->assertNotFound();
    }

    public function test_tenant_admin_can_export_only_its_own_settings(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/settings/export');

        $response->assertOk();
        $response->assertJsonPath('data.source_tenant_id', $this->source->id);
        $response->assertJsonPath('data.settings.return_window_days', 30);
    }

    public function test_export_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/settings/export')->assertUnauthorized();
        $this->getJson("/api/admin/v1/settings/tenants/{$this->source->id}/export")->assertUnauthorized();
    }

    /**
     * The onboarding round trip: export one tenant, replay it onto another.
     */
    public function test_exported_payload_can_be_imported_onto_another_tenant(): void
    {
        $export = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/settings/tenants/{$this->source->id}/export")
            ->json('data');

        $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [
                'version' => $export['version'],
                'settings' => $export['settings'],
            ])
            ->assertOk();

        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => $this->target->id,
            'return_window_days' => 30,
            'allow_guest_checkout' => 0,
            'vendor_marketplace_enabled' => 0,
        ]);

        // The source is untouched by importing FROM it.
        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => $this->source->id,
            'return_window_days' => 30,
        ]);
    }

    /**
     * Regression: the export emits real JSON booleans (`false`), so the
     * registry's boolean rule must accept them. It was originally `in:1,0`,
     * which rejected `false` and made an exported payload un-importable —
     * caught by the round-trip test above. Storage also has to normalise:
     * `(string) false` is '' in PHP, which reads back as TRUE.
     */
    public function test_boolean_round_trip_survives_export_and_import(): void
    {
        $export = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/settings/tenants/{$this->source->id}/export")
            ->json('data.settings');

        $this->assertFalse($export['allow_guest_checkout']);
        $this->assertTrue($export['vendor_product_auto_publish']);

        $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [
                'settings' => $export,
            ])
            ->assertOk();

        $reExport = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/settings/tenants/{$this->target->id}/export")
            ->json('data.settings');

        $this->assertSame($export, $reExport);
    }

    /**
     * A JSON `false` must persist as 0, not as an empty string that reads back
     * as true.
     */
    public function test_json_false_is_persisted_as_zero(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->putJson("/api/admin/v1/settings/tenants/{$this->target->id}", [
                'vendor_marketplace_enabled' => false,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => $this->target->id,
            'vendor_marketplace_enabled' => 0,
        ]);

        $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/settings/tenants/{$this->target->id}/export")
            ->assertJsonPath('data.settings.vendor_marketplace_enabled', false);
    }

    /**
     * The clone shortcut — the actual onboarding flow, no round trip needed.
     */
    public function test_import_can_clone_another_tenant_directly(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [
                'source_tenant_id' => $this->source->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => $this->target->id,
            'return_window_days' => 30,
            'allow_guest_checkout' => 0,
            'vendor_product_auto_publish' => 1,
        ]);
    }

    public function test_import_rejects_both_sources_at_once(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [
                'source_tenant_id' => $this->source->id,
                'settings' => ['return_window_days' => 21],
            ])
            ->assertStatus(422);
    }

    public function test_import_requires_a_source(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [])
            ->assertStatus(422);
    }

    /**
     * An import must not be a way to smuggle in a value a normal PUT refuses.
     */
    public function test_sparse_import_applies_only_the_submitted_settings(): void
    {
        $this->actingAs($this->admin, 'admin-api');
        $url = "/api/admin/v1/settings/tenants/{$this->target->id}";
        $before = $this->getJson($url.'/export')->assertOk()->json('data.settings');
        $reviewed = ['return_window_days' => 21, 'allow_guest_checkout' => false];

        $this->postJson($url.'/import', ['version' => 1, 'settings' => $reviewed])->assertOk();

        $after = $this->getJson($url.'/export')->assertOk()->json('data.settings');
        $this->assertSame(array_replace($before, $reviewed), $after);
    }

    public function test_import_validates_values_like_a_normal_write(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [
                'settings' => ['return_window_days' => -5],
            ]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('settings.return_window_days', $response->json('errors'));
    }

    public function test_import_rejects_unknown_keys(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [
                'settings' => ['not_a_setting' => 'x'],
            ]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('settings.not_a_setting', $response->json('errors'));
    }

    public function test_import_rejects_a_newer_payload_version(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [
                'version' => TenantSettingService::EXPORT_VERSION + 1,
                'settings' => ['return_window_days' => 21],
            ])
            ->assertStatus(422);
    }

    public function test_import_returns_404_for_an_unknown_target_tenant(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->postJson('/api/admin/v1/settings/tenants/999999/import', [
                'settings' => ['return_window_days' => 21],
            ])
            ->assertNotFound();
    }

    /**
     * Import is Admin-only: exposing it on the tenant surface would let a
     * tenant admin write `vendor_product_auto_publish`, which the whitelist
     * forbids one key at a time.
     */
    public function test_no_import_route_exists_on_the_tenant_surface(): void
    {
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->postJson('/api/tenant/v1/settings/import', [
                'settings' => ['vendor_product_auto_publish' => 1],
            ])
            ->assertNotFound();
    }

    /**
     * Import reuses update(), so it must invalidate the cache the same way.
     */
    public function test_imported_values_are_visible_immediately(): void
    {
        $service = app(TenantSettingServiceInterface::class);

        $this->assertSame(14, $service->findByTenantId($this->target->id)->return_window_days);

        $this->actingAs($this->admin, 'admin-api')
            ->postJson("/api/admin/v1/settings/tenants/{$this->target->id}/import", [
                'source_tenant_id' => $this->source->id,
            ])
            ->assertOk();

        $this->assertSame(30, $service->findByTenantId($this->target->id)->return_window_days);
    }
}
