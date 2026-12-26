<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\User\App\Models\User;

/**
 * REQ-043-004 — the storefront surface is guest-accessible, published-only
 * and tenant-scoped. Also covers REQ-043-005's requirement that moderated
 * content leaves the public surface.
 */
class CmsPublicReadTest extends CmsTestCase
{
    private function customer(int $tenantId): User
    {
        return User::create([
            'name' => 'Customer',
            'email' => "cms.customer.{$tenantId}@example.test",
            'phone' => '+97000009'.$tenantId,
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $tenantId,
        ]);
    }

    // --- Guest access (the core of REQ-043-004) ---

    public function test_guest_reads_a_published_page_without_authentication(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertOk()
            ->assertJsonPath('data.slug', 'shipping-policy')
            ->assertJsonPath('data.status', CmsPageStatus::PUBLISHED->value);
    }

    public function test_guest_cannot_read_a_draft_page(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::DRAFT);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();
    }

    public function test_guest_cannot_read_an_archived_page(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::ARCHIVED);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();
    }

    public function test_guest_cannot_read_another_tenants_published_page(): void
    {
        $this->createPage($this->tenantB->id, 'secret-policy', CmsPageStatus::PUBLISHED);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/secret-policy')
            ->assertNotFound();
    }

    public function test_guest_page_list_contains_only_published_pages_of_the_tenant(): void
    {
        $this->createPage($this->tenantA->id, 'live-page', CmsPageStatus::PUBLISHED);
        $this->createPage($this->tenantA->id, 'draft-page', CmsPageStatus::DRAFT);
        $this->createPage($this->tenantA->id, 'old-page', CmsPageStatus::ARCHIVED);
        $this->createPage($this->tenantB->id, 'other-tenant-page', CmsPageStatus::PUBLISHED);

        $slugs = array_column(
            $this->guest($this->tenantA->id)
                ->getJson('/api/user/v1/cms/pages')
                ->assertOk()
                ->json('data'),
            'slug'
        );

        $this->assertEquals(['live-page'], $slugs);
    }

    public function test_a_page_is_reachable_by_its_translated_slug(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED, [
            'en' => ['title' => 'Shipping Policy', 'slug' => 'shipping-policy', 'content' => 'EN'],
            'ar' => ['title' => 'سياسة الشحن', 'slug' => 'siyasat-alshahn', 'content' => 'AR'],
        ]);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/siyasat-alshahn')
            ->assertOk()
            ->assertJsonPath('data.slug', 'shipping-policy');
    }

    // --- Tenant resolution ---

    public function test_an_unresolvable_tenant_returns_404_not_500(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED);

        // No X-Tenant-Id, no token, no tenant subdomain in the test host.
        $this->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();
    }

    public function test_an_unknown_tenant_id_header_returns_404(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED);

        $this->guest(999999)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();
    }

    public function test_an_inactive_tenant_serves_no_content(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED);
        $this->tenantA->update(['is_active' => 0]);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();
    }

    public function test_an_authenticated_customer_gets_content_from_the_selected_storefront(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED);
        $this->createPage($this->tenantB->id, 'shipping-policy', CmsPageStatus::PUBLISHED, [
            'en' => ['title' => 'Shipping in Store B', 'slug' => 'shipping-policy', 'content' => 'Store B policy.'],
        ]);
        $customer = $this->customer($this->tenantA->id);

        // A global account can shop on another public storefront.
        $this->actingAs($customer, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantB->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertOk()
            ->assertJsonPath('data.title', 'Shipping in Store B');
    }

    public function test_an_authenticated_customer_cannot_override_the_storefront_host_with_a_header(): void
    {
        config(['tenancy.storefront_channel_hosts' => ['shop-a.example.test' => $this->tenantA->id]]);
        $this->createPage($this->tenantB->id, 'secret-policy', CmsPageStatus::PUBLISHED);
        $customer = $this->customer($this->tenantA->id);

        $this->actingAs($customer, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantB->id)
            ->getJson('https://shop-a.example.test/api/user/v1/cms/pages/secret-policy')
            ->assertNotFound();
    }

    // --- Lifecycle visible end to end (quickstart scenario 1) ---

    public function test_publishing_then_archiving_toggles_public_visibility(): void
    {
        $page = $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::DRAFT);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/publish")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertOk();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/archive")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();
    }

    // --- Storefront cache invalidation ---
    //
    // Published pages are cached per tenant+slug for 10 minutes, keyed by the
    // slug the guest actually asked for. Every one of these tests primes that
    // cache through the real endpoint first, so a write that fails to flush it
    // leaves content readable after it should have disappeared.

    public function test_archiving_a_page_read_by_its_translated_slug_clears_that_entry(): void
    {
        $page = $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED, [
            'en' => ['title' => 'Shipping', 'slug' => 'shipping-en', 'content' => 'How we ship.'],
        ]);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-en')
            ->assertOk();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/archive")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-en')
            ->assertNotFound();
    }

    public function test_moderating_a_cached_page_removes_it_from_the_public_surface(): void
    {
        $page = $this->createPage($this->tenantA->id, 'illegal-page', CmsPageStatus::PUBLISHED);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/illegal-page')
            ->assertOk();

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson("/api/admin/v1/cms/pages/{$page->id}/moderate")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/illegal-page')
            ->assertNotFound();
    }

    public function test_only_publishing_a_saved_draft_replaces_cached_live_content(): void
    {
        $page = $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED, [
            'en' => ['title' => 'Shipping', 'slug' => 'shipping-policy', 'content' => 'Original'],
        ]);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertJsonPath('data.content', 'Original');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/pages/{$page->id}", [
                'en' => ['title' => 'Shipping', 'slug' => 'shipping-policy', 'content' => 'Revised'],
            ])
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertJsonPath('data.content', 'Original');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/publish")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertOk()
            ->assertJsonPath('data.content', 'Revised');
    }

    public function test_renaming_a_published_slug_invalidates_the_old_entry(): void
    {
        $page = $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertOk();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/pages/{$page->id}", [
                'slug' => 'delivery-policy',
                'en' => ['title' => 'Delivery', 'slug' => 'delivery-policy'],
            ])
            ->assertOk();

        $this->guest($this->tenantA->id)->getJson('/api/user/v1/cms/pages/delivery-policy')->assertNotFound();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/publish")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/delivery-policy')
            ->assertOk();

        $this->guest($this->tenantA->id)->getJson('/api/user/v1/cms/pages/shipping-policy/redirect')
            ->assertOk()->assertJsonPath('data.to', '/page/delivery-policy')->assertJsonPath('data.status', 301);
    }

    public function test_deleting_a_published_page_retires_it_and_preserves_its_history(): void
    {
        $page = $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::PUBLISHED);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertOk();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/cms/pages/{$page->id}")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertNotFound();

        $this->assertDatabaseHas('cms_pages', ['id' => $page->id, 'status' => CmsPageStatus::ARCHIVED->value]);
        $this->assertDatabaseHas('cms_page_revisions', ['cms_page_id' => $page->id, 'revision' => 0]);
    }

    // --- Platform moderation (REQ-043-005) ---

    public function test_admin_can_force_archive_any_tenants_published_page(): void
    {
        $page = $this->createPage($this->tenantA->id, 'illegal-page', CmsPageStatus::PUBLISHED);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson("/api/admin/v1/cms/pages/{$page->id}/moderate")
            ->assertOk();

        $this->assertEquals(CmsPageStatus::ARCHIVED, $page->fresh()->status);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/pages/illegal-page')
            ->assertNotFound();
    }

    public function test_the_tenant_sees_the_moderated_status_on_its_next_read(): void
    {
        $page = $this->createPage($this->tenantA->id, 'illegal-page', CmsPageStatus::PUBLISHED);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson("/api/admin/v1/cms/pages/{$page->id}/moderate")
            ->assertOk();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson("/api/tenant/v1/cms/pages/{$page->id}")
            ->assertOk()
            ->assertJsonPath('data.status', CmsPageStatus::ARCHIVED->value);
    }

    public function test_moderation_bypasses_the_normal_transition_rules(): void
    {
        // draft → archived is legal for a tenant too, but draft is the state
        // a tenant cannot reach from archived without the restore path; what
        // matters here is that the platform never sees a 422.
        $page = $this->createPage($this->tenantA->id, 'illegal-page', CmsPageStatus::DRAFT);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson("/api/admin/v1/cms/pages/{$page->id}/moderate")
            ->assertOk();

        $this->assertEquals(CmsPageStatus::ARCHIVED, $page->fresh()->status);
    }

    public function test_admin_index_spans_tenants(): void
    {
        $this->createPage($this->tenantA->id, 'page-a', CmsPageStatus::PUBLISHED);
        $this->createPage($this->tenantB->id, 'page-b', CmsPageStatus::DRAFT);

        $slugs = array_column(
            $this->actingAs($this->platformAdmin, 'admin-api')
                ->getJson('/api/admin/v1/cms/pages')
                ->assertOk()
                ->json('data.data'),
            'slug'
        );

        $this->assertContains('page-a', $slugs);
        $this->assertContains('page-b', $slugs);
    }

    public function test_admin_endpoints_require_authentication(): void
    {
        $this->getJson('/api/admin/v1/cms/pages')->assertUnauthorized();
        $this->postJson('/api/admin/v1/cms/pages/1/moderate')->assertUnauthorized();
    }

    public function test_admin_moderate_returns_404_for_a_missing_page(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/cms/pages/999999/moderate')
            ->assertNotFound();
    }

    // --- The public surface is read-only ---

    /**
     * The storefront routes are registered GET-only, so a write verb is
     * rejected by the router (405) rather than reaching a controller.
     */
    public function test_the_public_surface_exposes_no_write_routes(): void
    {
        $this->postJson('/api/user/v1/cms/pages', ['slug' => 'x'])
            ->assertMethodNotAllowed();

        $this->deleteJson('/api/user/v1/cms/pages/shipping-policy')
            ->assertMethodNotAllowed();

        $this->postJson('/api/user/v1/cms/content-blocks/footer_text', [])
            ->assertMethodNotAllowed();
    }

    public function test_unknown_and_non_scalar_placements_use_the_private_not_found_response(): void
    {
        foreach (['=unknown', '%5B%5D=journal'] as $suffix) {
            $this->guest($this->tenantA->id)->getJson('/api/user/v1/cms/content-blocks?placement'.$suffix)
                ->assertNotFound()->assertJsonPath('success', false)->assertJsonPath('statusCode', 404)
                ->assertHeader('Cache-Control', 'no-store, private');
        }
    }
}
