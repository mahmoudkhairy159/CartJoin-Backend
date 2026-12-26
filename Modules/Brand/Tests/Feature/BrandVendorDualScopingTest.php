<?php

declare(strict_types=1);

namespace Modules\Brand\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Brand\App\Models\Brand;
use Modules\Brand\App\Models\BrandTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-034-001 (CRITICAL, NON-NEGOTIABLE) — Vendor Brand surface dual-scoping
 * via the shared ResolveVendorTenantMiddleware (from 030-vendor-audit).
 *
 * Before this audit, the Vendor BrandController resolved tenant scope from
 * VendorAdmin.tenant_id — an attribute that does not exist — so every
 * vendor brand request returned empty/404. Now the shared middleware
 * validates X-Tenant-ID + approved tenant_vendors row and merges the
 * resolved tenant_id into the request.
 *
 * This test pins the enforced contract:
 *   1. Approved workspace → 200 with brands for that tenant.
 *   2. Missing X-Tenant-ID → 404.
 *   3. Non-numeric X-Tenant-ID → 404.
 *   4. Pending/suspended/rejected relationship → 404.
 *   5. No relationship at all → 404.
 *   6. Cross-workspace brand invisible (brand in tenantB, workspace tenantA).
 *   7. 404 bodies identical (anti-enumeration).
 */
class BrandVendorDualScopingTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'brand-dual-vendor',
            'email' => 'brand-dual@example.test',
            'phone' => '+6000000001',
            'is_active' => 1,
        ]);

        // permission_type = all grants every vendorPermission: key so the
        // test isolates the dual-scope concern from RBAC.
        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Brand Dual Scope Admin',
            'email' => 'brand-dual-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'BDUAL_A',
            'email' => 'bdual-a@example.test',
            'phone' => '+6100000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'BDUAL_B',
            'email' => 'bdual-b@example.test',
            'phone' => '+6100000002',
            'is_active' => 1,
        ]);
    }

    /**
     * Create an approved tenant_vendors relationship.
     */
    private function approve(int $tenantId): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    /**
     * Create a tenant_vendors relationship in the given status.
     */
    private function relate(int $tenantId, TenantVendorStatus $status): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => $status->value,
        ]);
    }

    /**
     * Create an active brand in the given tenant.
     */
    private function createBrand(int $tenantId, string $name): Brand
    {
        $brand = Brand::create([
            'tenant_id' => $tenantId,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        BrandTranslation::create([
            'brand_id' => $brand->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$brand->id,
            'description' => "{$name} description",
        ]);

        return $brand;
    }

    // ─── Dual-Scoping Contract ──────────────────────────────────────────────

    public function test_reference_query_brand_search_respects_the_workspace_before_validation(): void
    {
        $this->approve($this->tenantA->id);
        $url = '/api/vendor/v1/brands?search[]=bad&page=0';
        $this->actingAs($this->vendorAdmin, 'vendor-api')->getJson($url)->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)->getJson($url)->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'page']);
    }

    public function test_approved_workspace_returns_brands_for_that_tenant(): void
    {
        $this->approve($this->tenantA->id);
        $brand = $this->createBrand($this->tenantA->id, 'Nike');

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.data.0.id', $brand->id);
    }

    public function test_search_paginates_matches_inside_the_approved_workspace(): void
    {
        $this->approve($this->tenantA->id);
        $this->createBrand($this->tenantA->id, 'Other name');
        $match = $this->createBrand($this->tenantA->id, 'Needle');
        $this->createBrand($this->tenantB->id, 'Needle in another workspace');

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands?search=needle&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $match->id);
    }

    public function test_approved_workspace_show_returns_brand(): void
    {
        $this->approve($this->tenantA->id);
        $brand = $this->createBrand($this->tenantA->id, 'Adidas');

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands/'.$brand->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $brand->id);
    }

    public function test_missing_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/brands');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_non_numeric_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', 'not-a-tenant')
            ->getJson('/api/vendor/v1/brands');

        $response->assertNotFound();
    }

    public function test_pending_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands');

        $response->assertNotFound();
    }

    public function test_suspended_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::SUSPENDED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands');

        $response->assertNotFound();
    }

    public function test_rejected_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::REJECTED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands');

        $response->assertNotFound();
    }

    public function test_no_relationship_returns_404(): void
    {
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands');

        $response->assertNotFound();
    }

    public function test_cross_workspace_brand_is_invisible(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        $brandB = $this->createBrand($this->tenantB->id, 'Tenant B Brand');

        // Active workspace is Tenant A — brand from Tenant B must not appear.
        $list = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands');

        $list->assertOk();
        $list->assertJsonMissing(['id' => $brandB->id]);

        // show() for a Tenant B brand must 404 when workspace is Tenant A.
        $show = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands/'.$brandB->id);

        $show->assertNotFound();
    }

    public function test_inactive_brand_returns_404_on_vendor_show(): void
    {
        $this->approve($this->tenantA->id);

        // Create an inactive brand
        $brand = Brand::create([
            'tenant_id' => $this->tenantA->id,
            'is_active' => 0,
            'sort_order' => 0,
        ]);

        BrandTranslation::create([
            'brand_id' => $brand->id,
            'locale' => 'en',
            'name' => 'Inactive Brand',
            'slug' => 'inactive-brand-'.$brand->id,
        ]);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands/'.$brand->id);

        $response->assertNotFound();
    }

    /**
     * Anti-enumeration regression guard — the 404 body for "no relationship"
     * and "pending relationship" must be identical so a caller cannot
     * probe which applies.
     */
    public function test_404_body_is_identical_for_missing_and_non_approved(): void
    {
        $missing = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands');

        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);
        $pending = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands');

        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame(404, $pending->getStatusCode());
        $this->assertSame($missing->json(), $pending->json());
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/brands')
            ->assertUnauthorized();
    }
}
