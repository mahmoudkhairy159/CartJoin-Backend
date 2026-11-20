<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Attribute;
use Modules\Product\App\Models\AttributeValue;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VendorInventoryVariantTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendor;

    private VendorAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->setLocale('en');
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        $this->admin = VendorAdmin::factory()->forVendor($this->vendor->id)
            ->withPermissions(['inventory.adjustments.create'])->create();
        $this->approve($this->tenant);
    }

    public function test_guest_cannot_list_variants(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/inventory/variants')->assertUnauthorized();
    }

    public function test_adjustment_permission_is_required(): void
    {
        $admin = VendorAdmin::factory()->forVendor($this->vendor->id)->withPermissions([])->create();

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/inventory/variants')->assertForbidden();
    }

    public function test_missing_or_unapproved_workspace_is_not_found(): void
    {
        $unapproved = Tenant::factory()->create();

        $this->actingAs($this->admin, 'vendor-api')
            ->getJson('/api/vendor/v1/inventory/variants')->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $unapproved->id)
            ->getJson('/api/vendor/v1/inventory/variants')->assertNotFound();
    }

    public function test_lookup_includes_variants_without_balances_and_is_read_only(): void
    {
        $variant = $this->variant($this->tenant, $this->vendor);
        $this->assertDatabaseCount('inventory_balances', 0);

        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson(route('vendor-api.inventory.variants.index', [], false))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('statusCode', 200)
            ->assertJsonPath('message', __('inventory::app.variants-retrieved'))
            ->assertJsonPath('data.data.0', [
                'variant_id' => $variant->id,
                'product_id' => $variant->product_id,
                'product_name' => 'Linen shirt',
                'variant_name' => 'Large navy',
                'sku' => $variant->sku,
            ]);

        $this->assertDatabaseCount('inventory_balances', 0);
        $this->assertDatabaseCount('inventory_locations', 0);
    }

    public function test_search_cannot_escape_vendor_or_tenant_scope(): void
    {
        $otherTenant = Tenant::factory()->create();
        $this->approve($otherTenant);
        $otherVendor = Vendor::factory()->create();
        $mine = $this->variant($this->tenant, $this->vendor);
        $theirs = $this->variant($this->tenant, $otherVendor);
        $elsewhere = $this->variant($otherTenant, $this->vendor);

        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/inventory/variants?'.http_build_query([
                'search' => 'Linen',
                'vendorId' => $otherVendor->id,
                'vendor_id' => $otherVendor->id,
                'tenantId' => $otherTenant->id,
                'tenant_id' => $otherTenant->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.variant_id', $mine->id)
            ->assertJsonMissing(['variant_id' => $theirs->id])
            ->assertJsonMissing(['variant_id' => $elsewhere->id]);
    }

    #[DataProvider('searchTerms')]
    public function test_search_matches_translated_names_and_sku(string $search): void
    {
        $variant = $this->variant($this->tenant, $this->vendor);

        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/inventory/variants?'.http_build_query(['search' => $search]))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.variant_id', $variant->id);
    }

    public static function searchTerms(): array
    {
        return [
            'product name' => ['Linen'],
            'Arabic product name' => ['كتان'],
            'variant name' => ['navy'],
            'Arabic variant name' => ['كحلي'],
            'SKU' => ['LOOKUP-'],
        ];
    }

    public function test_option_label_is_searchable_and_used_when_variant_has_no_name(): void
    {
        $variant = $this->variant($this->tenant, $this->vendor, false);
        $attribute = Attribute::create(['tenant_id' => $this->tenant->id, 'type' => 1]);
        $value = AttributeValue::create([
            'attribute_id' => $attribute->id,
            'en' => ['label' => 'Crimson', 'value' => 'crimson'],
            'ar' => ['label' => 'قرمزي', 'value' => 'crimson'],
        ]);
        $variant->attributeValues()->attach($value->id);

        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/inventory/variants?search=Crimson')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.variant_name', 'Crimson');

        $this->withHeader('Accept-Language', 'ar')
            ->getJson('/api/vendor/v1/inventory/variants?'.http_build_query(['search' => 'قرمزي']))
            ->assertOk()
            ->assertJsonPath('data.data.0.product_name', 'قميص كتان')
            ->assertJsonPath('data.data.0.variant_name', 'قرمزي')
            ->assertJsonPath('message', __('inventory::app.variants-retrieved', [], 'ar'));
    }

    public function test_lookup_uses_standard_pagination_and_empty_results(): void
    {
        $this->variant($this->tenant, $this->vendor);
        $second = $this->variant($this->tenant, $this->vendor);
        $this->variant($this->tenant, $this->vendor);

        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/inventory/variants?search=&page=2&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.variant_id', $second->id)
            ->assertJsonPath('data.pagination.mode', 'offset')
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.pagination.count', 1)
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.total_pages', 3)
            ->assertJsonPath('data.pagination.last_page', 3);

        $this->getJson('/api/vendor/v1/inventory/variants?search=does-not-exist')
            ->assertOk()->assertJsonPath('data.pagination.total', 0)->assertJsonPath('data.data', []);
    }

    public function test_invalid_query_returns_standard_validation_envelope(): void
    {
        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/inventory/variants?search[]=bad&page=0&per_page=101')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['search', 'page', 'per_page']);
    }

    private function approve(Tenant $tenant): void
    {
        TenantVendor::create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED,
        ]);
    }

    private function variant(Tenant $tenant, Vendor $vendor, bool $named = true): ProductVariant
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'type' => ProductType::VARIABLE,
            'name' => 'Linen shirt',
            'ar' => ['name' => 'قميص كتان', 'slug' => 'linen-'.uniqid()],
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenant->id,
            'sku' => 'LOOKUP-'.uniqid(),
            'price' => '10.00',
            'is_active' => 1,
            ...($named ? [
                'en' => ['name' => 'Large navy'],
                'ar' => ['name' => 'كبير كحلي'],
            ] : []),
        ]);
    }
}
