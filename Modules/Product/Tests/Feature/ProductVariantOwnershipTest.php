<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductTranslation;
use Modules\Product\App\Models\ProductVariant;
use Modules\Product\App\Models\ProductVariantTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-035-002 (CRITICAL, NON-NEGOTIABLE) — Variant IDOR prevention
 *
 * Before this audit, `ProductVariantController@update()` and `destroy()`
 * accepted only `{variantId}` and forwarded directly to
 * `ProductVariantService`, which never verified that the variant belonged to
 * the product. An attacker with tenant-admin access could modify/delete a
 * variant belonging to a completely different product by supplying the other
 * product's variant ID.
 *
 * Fix: controller routes now include `{productId}`; service methods accept
 * `$productId` and verify `(int) $variant->product_id === $productId` before
 * acting.
 *
 * This test pins:
 *   1. update with matching product_id/variant_id → 200.
 *   2. update with mismatched IDs → 404 (not-found, anti-enumeration).
 *   3. destroy with matching IDs → 200.
 *   4. destroy with mismatched IDs → 404.
 *   5. cross-tenant variant is invisible (tenant isolation).
 */
class ProductVariantOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantAdmin $tenantAdmin;

    private Product $productA;

    private Product $productB;

    private ProductVariant $variantA;

    private ProductVariant $variantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'VAR-OWN',
            'email' => 'var-own@example.test',
            'phone' => '+6100000020',
            'is_active' => 1,
        ]);

        $role = TenantRole::create([
            'tenant_id' => $this->tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);

        $this->tenantAdmin = TenantAdmin::factory()->create([
            'tenant_id' => $this->tenant->id,
            'role_id' => $role->id,
            'name' => 'Variant Owner Admin',
            'email' => 'var-own-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->productA = $this->createProduct('Product A', 'SKU-PA-001');
        $this->productB = $this->createProduct('Product B', 'SKU-PB-001');

        $this->variantA = $this->createVariant($this->productA, 'Variant A', 'SKU-PA-V1', 1999);
        $this->variantB = $this->createVariant($this->productB, 'Variant B', 'SKU-PB-V1', 2999);
    }

    private function createProduct(string $name, string $sku): Product
    {
        $product = Product::create([
            'tenant_id' => $this->tenant->id,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => $sku,
        ]);

        ProductTranslation::create([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$product->id,
            'description' => "{$name} description",
        ]);

        return $product;
    }

    private function createVariant(Product $product, string $name, string $sku, int $price): ProductVariant
    {
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $this->tenant->id,
            'sku' => $sku,
            'price' => $price,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        ProductVariantTranslation::create([
            // The column — and the model's `$fillable` — is `variant_id`.
            // `product_variant_id` is not fillable, so mass assignment dropped
            // it and the insert went in with no foreign key at all.
            'variant_id' => $variant->id,
            'locale' => 'en',
            'name' => $name,
            'description' => "{$name} description",
        ]);

        return $variant;
    }

    public function test_variant_list_pages_equal_sort_orders_within_the_requested_product(): void
    {
        $next = $this->createVariant($this->productA, 'Next Variant', 'SKU-PA-V2', 2299);
        $path = "/api/tenant/v1/product/products/{$this->productA->id}/variants";

        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson($path.'?per_page=1&page=3')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $next->id)
            ->assertJsonPath('data.data.0.name', 'Next Variant')
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.pagination.current_page', 3);
    }

    // ─── Matching IDs (happy path) ─────────────────────────────────────────

    public function test_update_with_matching_product_and_variant_returns_200(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->putJson("/api/tenant/v1/product/products/{$this->productA->id}/variants/{$this->variantA->id}", [
                'sku' => 'SKU-PA-V1-UPDATED',
                'price' => 2499,
            ]);

        $response->assertOk();
        $response->assertJsonPath('data.id', $this->variantA->id);
        $this->assertDatabaseHas('product_variants', [
            'id' => $this->variantA->id,
            'sku' => 'SKU-PA-V1-UPDATED',
            'price' => 2499,
        ]);
    }

    public function test_destroy_with_matching_product_and_variant_returns_200(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/variants/{$this->variantA->id}");

        $response->assertOk();
        $this->assertDatabaseMissing('product_variants', [
            'id' => $this->variantA->id,
        ]);
    }

    // ─── Mismatched IDs (IDOR prevention) ─────────────────────────────────

    public function test_update_with_mismatched_product_and_variant_returns_404(): void
    {
        // variantB belongs to productB, but we pass productA's ID.
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->putJson("/api/tenant/v1/product/products/{$this->productA->id}/variants/{$this->variantB->id}", [
                'sku' => 'HACKED-SKU',
                'price' => 1,
            ]);

        $response->assertNotFound();
        // Variant must remain untouched.
        $this->assertDatabaseHas('product_variants', [
            'id' => $this->variantB->id,
            'sku' => 'SKU-PB-V1',
            'price' => 2999,
        ]);
    }

    public function test_destroy_with_mismatched_product_and_variant_returns_404(): void
    {
        // variantB belongs to productB, but we pass productA's ID.
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/variants/{$this->variantB->id}");

        $response->assertNotFound();
        // Variant must still exist.
        $this->assertDatabaseHas('product_variants', [
            'id' => $this->variantB->id,
        ]);
    }

    // ─── Cross-tenant isolation ───────────────────────────────────────────

    public function test_variant_from_other_tenant_returns_404(): void
    {
        // Create a second tenant and a product/variant under it.
        $otherTenant = Tenant::create([
            'code' => 'VAR-OTHER',
            'email' => 'var-other@example.test',
            'phone' => '+6100000021',
            'is_active' => 1,
        ]);

        $otherProduct = Product::create([
            'tenant_id' => $otherTenant->id,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'SKU-OTHER-001',
        ]);

        ProductTranslation::create([
            'product_id' => $otherProduct->id,
            'locale' => 'en',
            'name' => 'Other Tenant Product',
            'slug' => 'other-tenant-product-'.$otherProduct->id,
            'description' => 'Other description',
        ]);

        $otherVariant = ProductVariant::create([
            'product_id' => $otherProduct->id,
            'tenant_id' => $otherTenant->id,
            'sku' => 'SKU-OTHER-V1',
            'price' => 5000,
            'is_active' => 1,
        ]);

        // Use productA's ID (same tenant) but otherVariant's ID (different tenant).
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->putJson("/api/tenant/v1/product/products/{$this->productA->id}/variants/{$otherVariant->id}", [
                'sku' => 'HACKED-CROSS-TENANT',
                'price' => 0,
            ]);

        $response->assertNotFound();
        $this->assertDatabaseHas('product_variants', [
            'id' => $otherVariant->id,
            'sku' => 'SKU-OTHER-V1',
            'price' => 5000,
        ]);
    }

    // ─── Nonexistent IDs ───────────────────────────────────────────────────

    public function test_update_nonexistent_variant_returns_404(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->putJson("/api/tenant/v1/product/products/{$this->productA->id}/variants/999999", [
                'sku' => 'NOPE',
                'price' => 0,
            ]);

        $response->assertNotFound();
    }

    public function test_destroy_nonexistent_variant_returns_404(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/variants/999999");

        $response->assertNotFound();
    }
}
