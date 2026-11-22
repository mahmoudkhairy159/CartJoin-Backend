<?php

declare(strict_types=1);

namespace Modules\FlashSale\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleTranslation;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-040-007 — Admin/Tenant CRUD coverage, auth gates, and validation.
 *
 * Tests the basic CRUD lifecycle across Admin (read/update) and Tenant
 * (CRUD + activate/end/cancel) surfaces. Does NOT duplicate stock-cap,
 * transition-race, scoping, or storefront tests (those have their own files).
 */
class FlashSaleControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Admin $platformAdmin;

    private TenantAdmin $tenantAdminA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'FCTRL_A',
            'email' => 'fctrl-a@example.test',
            'phone' => '+8000000501',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FCTRL_B',
            'email' => 'fctrl-b@example.test',
            'phone' => '+8000000502',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'fctrl_platform_admin',
            'email' => 'fctrl.platform@example.test',
            'phone' => '8100000501',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant A Admin',
            'username' => 'fctrl_tenant_a',
            'email' => 'fctrl.tenant.a@example.test',
            'phone' => '+8200000501',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    private function createFlashSale(int $tenantId): FlashSale
    {
        $sale = FlashSale::create([
            'tenant_id' => $tenantId,
            'status' => FlashSaleStatus::DRAFT->value,
        ]);

        FlashSaleTranslation::create([
            'flash_sale_id' => $sale->id,
            'locale' => 'en',
            'name' => 'Sale '.$sale->id,
            'slug' => 'sale-'.$sale->id,
            'description' => 'Test',
        ]);

        return $sale;
    }

    public function test_release_blocks_new_publication_without_removing_the_draft(): void
    {
        $sale = $this->createFlashSale((int) $this->tenantA->id);
        $sale->update(['starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);
        FeatureRelease::query()->where('key', FlashSaleRelease::KEY)->sole()->update(['enabled' => false]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/flash-sales/'.$sale->id.'/activate')
            ->assertForbidden()->assertJsonPath('data.reason', 'release_unavailable');
        $this->assertNull($sale->fresh()->published_at);
    }

    // ─── Admin CRUD ──────────────────────────────────────────────────────

    public function test_admin_index_lists_flash_sales(): void
    {
        $this->createFlashSale($this->tenantA->id);
        $this->createFlashSale($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/flash-sales')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_admin_show_returns_flash_sale(): void
    {
        $sale = $this->createFlashSale($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/flash-sales/'.$sale->id)
            ->assertOk()
            ->assertJsonPath('data.id', $sale->id);
    }

    public function test_admin_show_returns_404_for_missing(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/flash-sales/999999')
            ->assertNotFound();
    }

    public function test_admin_update_updates_metadata(): void
    {
        $sale = $this->createFlashSale($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson('/api/admin/v1/flash-sales/'.$sale->id, [
                'starts_at' => now()->toDateTimeString(),
                'ends_at' => now()->addDay()->toDateTimeString(),
                'en' => ['name' => 'Updated Name'],
            ])
            ->assertOk();
    }

    public function test_platform_can_stop_a_scheduled_campaign_and_audits_actor_and_reason(): void
    {
        $sale = $this->createFlashSale($this->tenantA->id);
        $sale->update(['published_at' => now(), 'starts_at' => now()->addHour(), 'ends_at' => now()->addDay()]);
        $route = '/api/admin/v1/flash-sales/'.$sale->id.'/moderate';

        $this->actingAs($this->platformAdmin, 'admin-api')->postJson($route, ['action' => 'end'])
            ->assertUnprocessable();
        $this->postJson($route, ['action' => 'end', 'reason' => 'Listing terms require review.'])
            ->assertOk()->assertJsonPath('data.phase', 'ended');

        $audit = AuditLog::query()->where('event', 'flash_sale.moderated')->where('subject_id', $sale->id)->firstOrFail();
        $this->assertEquals($this->tenantA->id, $audit->tenant_id);
        $this->assertEquals($this->platformAdmin->id, $audit->causer_id);
        $this->assertSame('Listing terms require review.', $audit->properties['reason']);
    }

    // ─── Tenant CRUD ────────────────────────────────────────────────────

    public function test_tenant_store_creates_flash_sale(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/flash-sales', [
                'en' => ['name' => 'New Sale', 'description' => 'Desc'],
                'ar' => ['name' => 'عرض جديد', 'description' => 'وصف'],
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('flash_sales', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_schedule_options_exposes_only_the_current_store_timezone(): void
    {
        $settings = app(TenantSettingServiceInterface::class);
        $settings->provision($this->tenantA->id);
        $settings->provision($this->tenantB->id);
        DB::table('tenant_settings')->where('tenant_id', $this->tenantA->id)->update(['timezone' => 'Africa/Cairo']);
        DB::table('tenant_settings')->where('tenant_id', $this->tenantB->id)->update(['timezone' => 'Asia/Riyadh']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sales/schedule-options?tenant_id='.$this->tenantB->id)
            ->assertOk()->assertJsonPath('data', ['timezone' => 'Africa/Cairo']);
    }

    public function test_tenant_show_returns_own_flash_sale(): void
    {
        $sale = $this->createFlashSale($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sales/'.$sale->id)
            ->assertOk()
            ->assertJsonPath('data.id', $sale->id);
    }

    public function test_tenant_show_cross_tenant_returns_404(): void
    {
        $saleB = $this->createFlashSale($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sales/'.$saleB->id)
            ->assertNotFound();
    }

    public function test_tenant_destroy_deletes_flash_sale(): void
    {
        $sale = $this->createFlashSale($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/flash-sales/'.$sale->id)
            ->assertOk();

        $this->assertDatabaseMissing('flash_sales', ['id' => $sale->id]);
    }

    // ─── Auth ────────────────────────────────────────────────────────────

    public function test_admin_index_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/flash-sales')
            ->assertUnauthorized();
    }

    public function test_tenant_store_requires_authentication(): void
    {
        $this->postJson('/api/tenant/v1/flash-sales', [
            'en' => ['name' => 'No Auth'],
        ])->assertUnauthorized();
    }

    // ─── Validation ────────────────────────────────────────────────────

    public function test_admin_update_validates_schedule(): void
    {
        $sale = $this->createFlashSale($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson('/api/admin/v1/flash-sales/'.$sale->id, [
                'starts_at' => now()->addDay()->toDateTimeString(),
                'ends_at' => now()->toDateTimeString(), // ends_at before starts_at
            ])
            ->assertStatus(422);
    }
}
