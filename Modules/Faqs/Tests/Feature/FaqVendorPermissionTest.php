<?php

declare(strict_types=1);

namespace Modules\Faqs\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Faqs\App\Models\Faq;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Faqs\App\Models\FaqCategoryTranslation;
use Modules\Faqs\App\Models\FaqTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-039-003 — Vendor FAQ surface permission gating and dual-scoping
 * via the shared ResolveVendorTenantMiddleware (from 030-vendor-audit).
 *
 * Tests that:
 *   1. A vendor admin with the permission key and approved workspace → 200.
 *   2. A vendor admin without the permission key → 403.
 *   3. Missing X-Tenant-ID → 404.
 *   4. Non-approved workspace → 404.
 *   5. No tenant_vendors relationship → 404.
 *   6. 404 bodies are identical (anti-enumeration).
 *   7. Cross-workspace FAQ invisible.
 */
class FaqVendorPermissionTest extends TestCase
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
            'slug' => 'faq-vendor',
            'email' => 'faq-vendor@example.test',
            'phone' => '+7000000001',
            'is_active' => 1,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => VendorRole::create([
                'vendor_id' => $this->vendor->id,
                'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'FAQ Vendor Admin',
            'email' => 'faq-vendor-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'FVEND_A',
            'email' => 'fvend-a@example.test',
            'phone' => '+7100000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FVEND_B',
            'email' => 'fvend-b@example.test',
            'phone' => '+7100000002',
            'is_active' => 1,
        ]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function approve(int $tenantId): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    private function relate(int $tenantId, TenantVendorStatus $status): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => $status->value,
        ]);
    }

    private function createCategory(int $tenantId, string $name): FaqCategory
    {
        $cat = FaqCategory::create([
            'tenant_id' => $tenantId,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        FaqCategoryTranslation::create([
            'faq_category_id' => $cat->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$cat->id,
        ]);

        return $cat;
    }

    private function createFaq(int $tenantId, string $question, string $answer): Faq
    {
        $category = $this->createCategory($tenantId, 'Help');
        $faq = Faq::create([
            'tenant_id' => $tenantId,
            'faq_category_id' => $category->id,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        FaqTranslation::create([
            'faq_id' => $faq->id,
            'locale' => 'en',
            'question' => $question,
            'answer' => $answer,
        ]);

        return $faq;
    }

    // ─── Permission Gating ──────────────────────────────────────────────

    /**
     * VendorRole::PERMISSION_TYPE_ALL grants every vendorPermission: key,
     * so this isolates the dual-scope concern from RBAC.
     */
    public function test_reference_query_faq_filters_validate_inside_the_selected_workspace(): void
    {
        $this->approve($this->tenantA->id);
        $url = '/api/vendor/v1/faqs?faq_category_id[]=1&search[]=bad&per_page=0';
        $this->actingAs($this->vendorAdmin, 'vendor-api')->getJson($url)->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors(['faqCategoryId', 'search', 'per_page']);
        $this->getJson('/api/vendor/v1/faq-categories?search[]=x&page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'page']);
        $this->getJson('/api/vendor/v1/faqs?search='.str_repeat('x', 160).'&perPage=5')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 5);
    }

    public function test_reference_query_public_faq_uses_customer_category_key_and_page_aliases(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $this->getJson('/api/user/v1/faqs?categoryId[]=2&search[]=x&per_page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id', 'search', 'per_page']);
        $this->getJson('/api/user/v1/faq-categories?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson('/api/user/v1/faqs?search='.str_repeat('x', 160).'&perPage=7')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 7);
    }

    public function test_approved_workspace_with_all_permissions_returns_200(): void
    {
        $this->approve($this->tenantA->id);
        $faq = $this->createFaq($this->tenantA->id, 'Vendor FAQ Q', 'Vendor FAQ A');

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.data.0.id', $faq->id);
    }

    public function test_approved_workspace_show_returns_faq(): void
    {
        $this->approve($this->tenantA->id);
        $faq = $this->createFaq($this->tenantA->id, 'Show Q', 'Show A');

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs/'.$faq->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $faq->id);
    }

    /**
     * A vendor admin with a role that has NO permissions for faqs.show
     * should receive 403 from the vendorPermission middleware.
     */
    public function test_vendor_without_permission_gets_403(): void
    {
        // Create a second vendor admin with a role that has no permissions.
        // There is no PERMISSION_TYPE_NONE: a role grants either everything
        // or an explicit list, so "no permissions" is CUSTOM with an empty
        // list.
        $restrictedRole = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => [],
        ]);

        $restrictedAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $restrictedRole->id,
            'name' => 'Restricted Vendor',
            'email' => 'restricted@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->approve($this->tenantA->id);

        $response = $this->actingAs($restrictedAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs');

        $response->assertStatus(403);
        $response->assertJsonPath('statusCode', 403);
    }

    // ─── Dual-Scoping ───────────────────────────────────────────────────

    public function test_missing_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/faqs');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_non_approved_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs');

        $response->assertNotFound();
    }

    public function test_no_relationship_returns_404(): void
    {
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs');

        $response->assertNotFound();
    }

    public function test_cross_workspace_faq_is_invisible(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);
        $faqB = $this->createFaq($this->tenantB->id, 'Tenant B FAQ', 'Tenant B Answer');

        // List with Tenant A workspace — Tenant B FAQ must not appear
        $list = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs');

        $list->assertOk();
        $list->assertJsonMissing(['id' => $faqB->id]);

        // Show with Tenant A workspace — Tenant B FAQ must 404
        $show = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs/'.$faqB->id);

        $show->assertNotFound();
    }

    /**
     * Anti-enumeration: 404 bodies must be identical across failure modes.
     */
    public function test_404_body_is_identical_for_missing_and_non_approved(): void
    {
        $missing = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs');

        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);
        $pending = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs');

        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame(404, $pending->getStatusCode());
        $this->assertSame($missing->json(), $pending->json());
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs')
            ->assertUnauthorized();
    }

    // ─── FAQ Categories Vendor Surface ───────────────────────────────────

    public function test_approved_workspace_returns_categories(): void
    {
        $this->approve($this->tenantA->id);
        $cat = $this->createCategory($this->tenantA->id, 'Vendor Cat');

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faq-categories');

        $response->assertOk();
        $response->assertJsonPath('data.data.0.id', $cat->id);
    }
}
