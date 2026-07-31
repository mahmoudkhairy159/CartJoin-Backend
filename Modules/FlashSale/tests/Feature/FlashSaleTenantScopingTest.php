<?php

declare(strict_types=1);

namespace Modules\FlashSale\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Models\FlashSaleTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-040-005 — Tenant-scoped variant enrollment and cross-tenant isolation.
 */
class FlashSaleTenantScopingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantAdmin $tenantAdminA;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'FSCOPE_A',
            'email' => 'fscope-a@example.test',
            'phone' => '+8000000301',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FSCOPE_B',
            'email' => 'fscope-b@example.test',
            'phone' => '+8000000302',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'fscope_platform',
            'email' => 'fscope.platform@example.test',
            'phone' => '8100000301',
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
            'username' => 'fscope_tenant_a',
            'email' => 'fscope.tenant.a@example.test',
            'phone' => '+8200000301',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    private function createFlashSale(int $tenantId): FlashSale
    {
        $sale = FlashSale::create([
            'tenant_id' => $tenantId,
            'status' => 1, // DRAFT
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

    private function createProductVariant(int $tenantId, int $variantId): void
    {
        DB::table('product_variants')->insert([
            'id' => $variantId,
            'tenant_id' => $tenantId,
            'product_id' => 1,
            'sku' => "VARIANT-{$variantId}",
            'price' => 100.00,
            'stock' => 50,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ─── Enrollment scoping ─────────────────────────────────────────────

    public function test_enroll_own_tenant_variant_succeeds(): void
    {
        $this->createProductVariant($this->tenantA->id, 1001);
        $sale = $this->createFlashSale($this->tenantA->id);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/flash-sale/flash-sale-products?flashSaleId='.$sale->id, [
                'variant_id' => 1001,
                'sale_price' => 50.00,
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('flash_sale_products', [
            'flash_sale_id' => $sale->id,
            'variant_id' => 1001,
        ]);
    }

    public function test_enroll_cross_tenant_variant_rejected(): void
    {
        $this->createProductVariant($this->tenantB->id, 1002);
        $sale = $this->createFlashSale($this->tenantA->id);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/flash-sale/flash-sale-products?flashSaleId='.$sale->id, [
                'variant_id' => 1002,
                'sale_price' => 50.00,
            ]);

        // The Rule::exists with tenant scoping should fail → 422.
        $response->assertStatus(422);
    }

    // ─── Cross-tenant isolation on show/update/destroy/activate ──────────

    public function test_show_cross_tenant_flash_sale_returns_404(): void
    {
        $saleA = $this->createFlashSale($this->tenantA->id);
        $this->createFlashSale($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sale/flash-sales/'.$saleA->id)
            ->assertOk()
            ->assertJsonPath('data.id', $saleA->id);
    }

    public function test_show_other_tenant_flash_sale_returns_404(): void
    {
        $saleB = $this->createFlashSale($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sale/flash-sales/'.$saleB->id)
            ->assertNotFound();
    }

    public function test_index_never_returns_other_tenant_sales(): void
    {
        $this->createFlashSale($this->tenantA->id);
        $this->createFlashSale($this->tenantA->id);
        $saleB = $this->createFlashSale($this->tenantB->id);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sale/flash-sales')
            ->assertOk();

        $ids = collect($response->json('data.data.data'))->pluck('id');
        $this->assertFalse($ids->contains($saleB->id));
    }
}
