<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Product\App\Contracts\ProductVariantServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Attribute;
use Modules\Product\App\Models\AttributeGroup;
use Modules\Product\App\Models\AttributeValue;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;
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

    private function createValue(int $tenantId): AttributeValue
    {
        $group = AttributeGroup::create(['tenant_id' => $tenantId, 'sort_order' => 1]);
        $attribute = Attribute::create([
            'tenant_id' => $tenantId,
            'attribute_group_id' => $group->id,
            'type' => 1,
            'is_filterable' => 1,
            'is_required' => 0,
        ]);

        return AttributeValue::create(['attribute_id' => $attribute->id, 'sort_order' => 1]);
    }

    public function test_variant_picker_lists_translated_groups_attributes_and_values_for_multiple_dimensions(): void
    {
        foreach (['Size' => 'Large', 'Color' => 'Blue'] as $dimension => $label) {
            $value = $this->createValue($this->tenant->id);
            $value->attribute->attributeGroup->translations()->create(['locale' => 'en', 'name' => $dimension.' group']);
            $value->attribute->translations()->create(['locale' => 'en', 'name' => $dimension]);
            $value->translations()->create(['locale' => 'en', 'label' => $label, 'value' => $label]);
        }
        $this->createValue(Tenant::factory()->create()->id);

        $path = '/api/tenant/v1/product/attributes';
        $this->actingAs($this->tenantAdmin, 'tenant-api')->withHeader('Accept-Language', 'en');
        $page = $this->getJson($path.'?sortBy=id&sortDirection=asc')->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.name', 'Size')
            ->assertJsonPath('data.data.0.attribute_group.name', 'Size group')
            ->assertJsonPath('data.data.0.values.0.translations.en.label', 'Large')
            ->assertJsonPath('data.data.1.translations.en.name', 'Color')
            ->assertJsonPath('data.data.1.attribute_group.name', 'Color group')
            ->assertJsonPath('data.data.1.values.0.value', 'Blue');
        $this->getJson($path.'/'.$page->json('data.data.1.id'))->assertOk()
            ->assertJsonPath('data.attribute_group.name', 'Color group')
            ->assertJsonPath('data.values.0.label', 'Blue');
    }

    public function test_variant_generation_rejects_mixed_and_repeated_dimensions_before_creating_variants(): void
    {
        $size = $this->createValue($this->tenant->id);
        $otherSize = AttributeValue::create(['attribute_id' => $size->attribute_id, 'sort_order' => 2]);
        $color = $this->createValue($this->tenant->id);
        $variantCount = ProductVariant::count();
        $path = "/api/tenant/v1/product/products/{$this->productA->id}/variants/generate";

        $this->actingAs($this->tenantAdmin, 'tenant-api')->withHeader('Accept-Language', 'ar');
        $this->postJson($path, ['matrix' => [[$size->id, $color->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors([
                'matrix.0.1' => __('product::app.products.variant-mixed-attributes', [], 'ar'),
            ]);
        $this->postJson($path, ['matrix' => [[$size->id], [$otherSize->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('matrix.1');
        $this->assertDatabaseCount('product_variants', $variantCount);
    }

    public function test_variant_generation_advances_the_sku_cursor_across_existing_suffixes_without_skipping_gaps(): void
    {
        $value = $this->createValue($this->tenant->id);
        $ids = [$value->id];
        foreach ([2, 3] as $order) {
            $ids[] = AttributeValue::create(['attribute_id' => $value->attribute_id, 'sort_order' => $order])->id;
        }
        $prefix = $this->tenant->code.'-'.$this->productA->sku.'-';
        foreach ([1, 2, 4] as $taken) {
            $this->createVariant($this->productB, 'Taken '.$taken, $prefix.$taken, 100);
        }
        $probes = [];
        DB::listen(static function (QueryExecuted $query) use (&$probes, $prefix): void {
            if (str_contains($query->sql, 'product_variants') && str_contains(strtolower($query->sql), 'select exists')) {
                foreach ($query->bindings as $binding) {
                    if (is_string($binding) && str_starts_with($binding, $prefix)) {
                        $probes[] = $binding;
                    }
                }
            }
        });

        $path = "/api/tenant/v1/product/products/{$this->productA->id}/variants/generate";
        $created = $this->actingAs($this->tenantAdmin, 'tenant-api')->postJson($path, ['matrix' => [$ids]])
            ->assertCreated()->assertJsonCount(3, 'data')->json('data');
        $this->assertSame([$prefix.'3', $prefix.'5', $prefix.'6'], array_column($created, 'sku'));
        $this->assertSame([0, 1, 2], array_column($created, 'sort_order'));
        $this->assertSame(array_map(fn (int $i): string => $prefix.$i, range(1, 6)), $probes);
    }

    public function test_scoped_generation_accepts_the_dashboard_matrix_and_rejects_foreign_values(): void
    {
        $own = $this->createValue($this->tenant->id);
        $foreign = $this->createValue(Tenant::factory()->create()->id);
        $path = "/api/tenant/v1/product/products/{$this->productA->id}/variants/generate";

        $this->actingAs($this->tenantAdmin, 'tenant-api');
        $this->postJson($path, ['matrix' => [[$own->id, $foreign->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('matrix.0.1')->assertJsonMissingValidationErrors('matrix.0.0');
        $this->postJson($path, ['matrix' => [[$own->id]]])->assertCreated()->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('product_variant_attributes', ['attribute_value_id' => $own->id]);
        $this->assertDatabaseMissing('product_variant_attributes', ['attribute_value_id' => $foreign->id]);
    }

    public function test_multidimensional_variants_return_translated_attributes_on_generation_and_edit(): void
    {
        $matrix = [];
        foreach (['Size' => ['Small', 'Large'], 'Color' => ['Blue', 'Green']] as $dimension => [$first, $second]) {
            $value = $this->createValue($this->tenant->id);
            $value->attribute->translations()->create(['locale' => 'en', 'name' => $dimension]);
            $other = AttributeValue::create(['attribute_id' => $value->attribute_id, 'sort_order' => 2]);
            $value->translations()->create(['locale' => 'en', 'label' => $first, 'value' => $first]);
            $other->translations()->create(['locale' => 'en', 'label' => $second, 'value' => $second]);
            $matrix[] = [$value->id, $other->id];
        }

        $this->actingAs($this->tenantAdmin, 'tenant-api')->withHeader('Accept-Language', 'en');
        $path = "/api/tenant/v1/product/products/{$this->productA->id}/variants";
        $created = $this->postJson($path.'/generate', ['matrix' => $matrix])
            ->assertCreated()->assertJsonCount(4, 'data');
        $this->assertEqualsCanonicalizing(['Small', 'Blue'], array_column($created->json('data.0.attribute_values'), 'label'));
        $edited = $this->putJson($path.'/'.$created->json('data.0.id'), ['price' => 75])
            ->assertOk()->assertJsonCount(2, 'data.attribute_values');
        $this->assertEqualsCanonicalizing(['Size', 'Color'], collect($edited->json('data.attribute_values'))->pluck('attribute.name')->all());
    }

    public function test_variant_paging_is_validated_after_the_parent_is_resolved(): void
    {
        $this->actingAs($this->tenantAdmin, 'tenant-api');
        $base = '/api/tenant/v1/product/products';
        $url = "{$base}/{$this->productA->id}/variants";
        $this->getJson("{$base}/unknown/variants?page[]=1")->assertNotFound();
        $this->getJson("{$base}/999999/variants?page[]=1")->assertNotFound();
        $this->getJson($url.'?page[]=1&per_page=-4')->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['page', 'per_page']]);
        $this->getJson($url.'?page=2&perPage=500')->assertOk()
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 100);
    }

    public function test_scoped_generation_hides_another_stores_product(): void
    {
        $foreign = Product::create([
            'tenant_id' => Tenant::factory()->create()->id,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::DRAFT->value,
            'sku' => 'SKU-FOREIGN',
        ]);
        $value = $this->createValue($this->tenant->id);
        $variantCount = ProductVariant::count();
        $path = "/api/tenant/v1/product/products/{$foreign->id}/variants";
        $this->actingAs($this->tenantAdmin, 'tenant-api');
        $this->getJson($path)->assertNotFound();
        $this->postJson($path.'/generate', [])->assertNotFound();
        $this->postJson($path.'/generate', ['matrix' => [[$value->id]]])->assertNotFound();
        $this->assertDatabaseCount('product_variants', $variantCount);
    }

    public function test_scoped_generation_limits_each_batch_to_500_combinations_and_rejects_duplicate_ids(): void
    {
        $value = $this->createValue($this->tenant->id);
        AttributeValue::insert(array_fill(0, 500, ['attribute_id' => $value->attribute_id, 'sort_order' => 1]));
        $ids = AttributeValue::where('attribute_id', $value->attribute_id)->orderBy('id')->pluck('id')->all();
        $path = "/api/tenant/v1/product/products/{$this->productA->id}/variants/generate";
        // Keep real request validation, without writing 500 variants in a boundary test.
        $this->mock(ProductVariantServiceInterface::class)->shouldReceive('generate')->once()->andReturn(collect());
        $this->actingAs($this->tenantAdmin, 'tenant-api');
        $lookups = 0;
        DB::listen(static function (QueryExecuted $query) use (&$lookups): void {
            if (str_contains($query->sql, 'attribute_values')) {
                $lookups++;
            }
        });
        $this->postJson($path, ['matrix' => [array_slice($ids, 0, 500)]])->assertCreated();
        $this->assertSame(1, $lookups, 'Resolve all selected values in one scoped query.');
        $this->postJson($path, ['matrix' => [$ids]])->assertUnprocessable()->assertJsonValidationErrors('matrix')
            ->assertJsonPath('errors.matrix.0', __('product::app.products.variant-batch-limit', ['limit' => 500]));
        $this->postJson($path, ['matrix' => array_chunk($ids, 1)])
            ->assertUnprocessable()->assertJsonValidationErrors('matrix');
        $this->postJson($path, ['matrix' => [array_slice($ids, 0, 500), [$ids[500]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('matrix');
        $this->postJson($path, ['matrix' => array_chunk(array_slice($ids, 0, 20), 2)])
            ->assertUnprocessable()->assertJsonValidationErrors('matrix');
        $this->assertSame(1, $lookups, 'Oversized matrices must be rejected before any value query.');
        $this->postJson($path, ['matrix' => [[$value->id, (string) $value->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('matrix.0.1');
        $this->postJson($path, ['matrix' => [[$value->id], [$value->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('matrix.1.0');
    }

    public function test_scoped_update_rejects_another_products_image_and_another_stores_attribute(): void
    {
        Storage::fake('s3');
        $foreign = $this->createValue(Tenant::factory()->create()->id);
        $image = ProductImage::create(['product_id' => $this->productB->id, 'path' => 'product-b.jpg']);
        $path = "/api/tenant/v1/product/products/{$this->productA->id}/variants/{$this->variantA->id}";
        $this->actingAs($this->tenantAdmin, 'tenant-api');
        $this->putJson($path, ['attributeValues' => [$foreign->id]])->assertUnprocessable()->assertJsonValidationErrors('attributeValues.0');
        $this->putJson($path, ['image_id' => $image->id])->assertUnprocessable()->assertJsonValidationErrors('image_id');
        $this->assertDatabaseMissing('product_variant_attributes', ['attribute_value_id' => $foreign->id]);
        $this->assertNull($this->variantA->refresh()->image_id);
        $this->withHeader('Accept-Language', 'ar')
            ->putJson("/api/tenant/v1/product/products/{$this->productA->id}/variants/{$this->variantB->id}", ['price' => 200])
            ->assertNotFound();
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
