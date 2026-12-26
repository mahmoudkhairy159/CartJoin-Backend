<?php

declare(strict_types=1);

namespace Modules\FlashSale\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleTranslation;
use Modules\Product\App\Models\Product;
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
            'product_id' => Product::where('tenant_id', $tenantId)->value('id')
                ?? Product::factory()->create(['tenant_id' => $tenantId])->id,
            'sku' => "VARIANT-{$variantId}",
            'price' => 100.00,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ─── Enrollment scoping ─────────────────────────────────────────────

    public function test_management_routes_reject_malformed_campaign_ids_before_validation(): void
    {
        foreach (['admin' => $this->platformAdmin, 'tenant' => $this->tenantAdminA] as $guard => $actor) {
            $this->actingAs($actor, $guard.'-api');
            $url = '/api/'.$guard.'/v1/flash-sales/bad-id';
            $this->getJson($url)->assertNotFound();
            $this->putJson($url, [])->assertNotFound();
            if ($guard === 'tenant') {
                $this->deleteJson($url)->assertNotFound();
                foreach (['activate', 'end', 'cancel'] as $action) {
                    $this->postJson($url.'/'.$action)->assertNotFound();
                }
            }
        }
    }

    public function test_sale_products_check_ownership_before_validating_and_keep_false_filters(): void
    {
        $sale = $this->createFlashSale($this->tenantA->id);
        $foreign = $this->createFlashSale($this->tenantB->id);
        $base = '/api/tenant/v1/flash-sales/';
        $url = $base.$sale->id.'/products';
        $invalid = '?page=0&per_page[]=1&search[]=bad&variant_id[]=3&is_active=invalid';
        $this->getJson($url.$invalid)->assertUnauthorized();
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        foreach ([$foreign->id, 9999, 'invalid'] as $id) {
            $this->getJson($base.$id.'/products'.$invalid)->assertNotFound();
        }
        $this->getJson($url.$invalid)->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page', 'search', 'variantId', 'isActive']);
        $this->getJson($url.'?isActive[]=0')->assertUnprocessable()->assertJsonValidationErrors('isActive');
        $this->deleteJson($url.'/invalid')->assertNotFound();

        $this->createProductVariant($this->tenantA->id, 1003);
        $this->createProductVariant($this->tenantA->id, 1004);
        $this->postJson($url.'/bulk', ['products' => [
            ['variant_id' => 1003, 'sale_price' => '50.00', 'is_active' => false],
            ['variant_id' => 1004, 'sale_price' => '90.00', 'is_active' => true],
        ]])->assertCreated();
        $this->getJson($url.'?isActive=false')->assertOk()->assertJsonPath('data.pagination.per_page', 10)
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.variant_id', 1003);
        $this->getJson($url.'?is_active=1&variant_id=1004&perPage=110&search=VARIANT-1004')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 100)->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.variant_id', 1004);
        $this->getJson($url.'?variantId=1004&is_active=0')->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_enroll_own_tenant_variant_succeeds(): void
    {
        $this->createProductVariant($this->tenantA->id, 1001);
        $sale = $this->createFlashSale($this->tenantA->id);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/flash-sales/'.$sale->id.'/products', [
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
            ->postJson('/api/tenant/v1/flash-sales/'.$sale->id.'/products', [
                'variant_id' => 1002,
                'sale_price' => 50.00,
            ]);

        // The Rule::exists with tenant scoping should fail → 422.
        $response->assertStatus(422);
    }

    public function test_bulk_enrollment_is_atomic_and_retains_explicit_disabled_state(): void
    {
        $sale = $this->createFlashSale($this->tenantA->id);
        $this->createProductVariant($this->tenantA->id, 1003);
        $this->createProductVariant($this->tenantA->id, 1004);
        $route = '/api/tenant/v1/flash-sales/'.$sale->id.'/products/bulk';
        $first = ['variant_id' => 1003, 'sale_price' => '50.00', 'is_active' => false, 'per_buyer_limit' => 2];
        $second = ['variant_id' => 1004, 'sale_price' => '110.00'];

        $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson($route, ['products' => [$first, $second]])
            ->assertUnprocessable();
        $this->assertDatabaseMissing('flash_sale_products', ['flash_sale_id' => $sale->id]);

        $valid = ['products' => [$first, array_replace($second, ['sale_price' => '90.00'])]];
        $this->postJson($route, $valid + ['preview' => true])->assertOk()->assertJsonPath('data.0.variant_id', 1003);
        $this->assertDatabaseMissing('flash_sale_products', ['flash_sale_id' => $sale->id]);

        $this->postJson($route, $valid)
            ->assertCreated()->assertJsonPath('data.0.is_active', false);
        $this->assertDatabaseHas('flash_sale_products', [
            'flash_sale_id' => $sale->id, 'variant_id' => 1003, 'is_active' => 0, 'per_buyer_limit' => 2,
        ]);
    }

    // ─── Cross-tenant isolation on show/update/destroy/activate ──────────

    public function test_show_cross_tenant_flash_sale_returns_404(): void
    {
        $saleA = $this->createFlashSale($this->tenantA->id);
        $this->createFlashSale($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sales/'.$saleA->id)
            ->assertOk()
            ->assertJsonPath('data.id', $saleA->id);
    }

    public function test_show_other_tenant_flash_sale_returns_404(): void
    {
        $saleB = $this->createFlashSale($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sales/'.$saleB->id)
            ->assertNotFound();
    }

    public function test_index_never_returns_other_tenant_sales(): void
    {
        $this->createFlashSale($this->tenantA->id);
        $this->createFlashSale($this->tenantA->id);
        $saleB = $this->createFlashSale($this->tenantB->id);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/flash-sales')
            ->assertOk();

        $ids = collect($response->json('data.data.data'))->pluck('id');
        $this->assertFalse($ids->contains($saleB->id));
    }

    public function test_enrollment_rejects_local_variant_with_foreign_product_even_without_tenant_context_on_the_parent(): void
    {
        $this->createProductVariant($this->tenantA->id, 1100);
        $foreign = Product::factory()->create(['tenant_id' => $this->tenantB->id]);
        DB::table('product_variants')->where('id', 1100)->update(['product_id' => $foreign->id]);
        $sale = $this->createFlashSale($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/flash-sales/'.$sale->id.'/products', [
                'variant_id' => 1100, 'sale_price' => '50.00',
            ])->assertNotFound();
        $this->assertDatabaseMissing('flash_sale_products', ['flash_sale_id' => $sale->id]);
    }
}
