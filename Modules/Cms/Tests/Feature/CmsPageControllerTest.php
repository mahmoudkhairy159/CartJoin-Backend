<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use Modules\Cms\App\Enums\CmsPageStatus;

/**
 * REQ-043-001 — page CRUD, lifecycle transitions and per-tenant slug
 * uniqueness, plus the auth/permission/validation gates (REQ-043-006/007).
 */
class CmsPageControllerTest extends CmsTestCase
{
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'about-us',
            'sort_order' => 1,
            'en' => [
                'title' => 'About Us',
                'slug' => 'about-us',
                'content' => 'Who we are.',
                'meta_title' => 'About',
                'meta_description' => 'About the shop',
            ],
            'ar' => [
                'title' => 'من نحن',
                'slug' => 'man-nahnu',
                'content' => 'من نحن.',
            ],
        ], $overrides);
    }

    // --- Tenant CRUD ---

    public function test_tenant_store_creates_a_draft_page_for_own_tenant(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload())
            ->assertCreated();

        $this->assertDatabaseHas('cms_pages', [
            'tenant_id' => $this->tenantA->id,
            'slug' => 'about-us',
            'status' => CmsPageStatus::DRAFT->value,
        ]);
        $this->assertDatabaseHas('cms_page_translations', ['title' => 'About Us']);
    }

    public function test_tenant_store_generates_unique_slugs_from_titles(): void
    {
        $payload = $this->validPayload();
        unset($payload['slug'], $payload['en']['slug'], $payload['ar']['slug']);

        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $this->postJson('/api/tenant/v1/cms/pages', $payload)->assertCreated();
        $this->postJson('/api/tenant/v1/cms/pages', $payload)->assertCreated();

        foreach (['about-us', 'about-us-2'] as $slug) {
            $this->assertDatabaseHas('cms_pages', ['tenant_id' => $this->tenantA->id, 'slug' => $slug]);
            $this->assertDatabaseHas('cms_page_translations', ['locale' => 'en', 'slug' => $slug]);
        }
    }

    public function test_tenant_store_ignores_body_tenant_id(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload([
                'tenant_id' => $this->tenantB->id,
            ]))
            ->assertCreated();

        // Every tenant is provisioned with default pages, so tenant B has
        // rows of its own — what must not have happened is *this* page
        // landing there.
        $this->assertDatabaseMissing('cms_pages', [
            'tenant_id' => $this->tenantB->id,
            'slug' => 'about-us',
        ]);
        $this->assertDatabaseHas('cms_pages', [
            'tenant_id' => $this->tenantA->id,
            'slug' => 'about-us',
        ]);
    }

    public function test_tenant_store_cannot_publish_directly(): void
    {
        // A body-supplied status must not bypass the publish permission.
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload([
                'status' => CmsPageStatus::PUBLISHED->value,
            ]))
            ->assertCreated();

        $this->assertDatabaseHas('cms_pages', [
            'slug' => 'about-us',
            'status' => CmsPageStatus::DRAFT->value,
        ]);
    }

    public function test_tenant_index_lists_only_own_pages(): void
    {
        $this->createPage($this->tenantA->id, 'page-a');
        $this->createPage($this->tenantB->id, 'page-b');

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/cms/pages')
            ->assertOk();

        $slugs = array_column($response->json('data.data'), 'slug');

        $this->assertContains('page-a', $slugs);
        $this->assertNotContains('page-b', $slugs);
    }

    public function test_tenant_show_returns_own_page(): void
    {
        $page = $this->createPage($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson("/api/tenant/v1/cms/pages/{$page->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $page->id);
    }

    public function test_tenant_update_updates_own_page(): void
    {
        $page = $this->createPage($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/pages/{$page->id}", [
                'en' => ['title' => 'Updated Title', 'slug' => 'updated-title'],
            ])
            ->assertOk();

        $this->assertDatabaseHas('cms_page_translations', ['title' => 'Updated Title']);
    }

    public function test_tenant_destroy_deletes_own_page(): void
    {
        $page = $this->createPage($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/cms/pages/{$page->id}")
            ->assertOk();

        $this->assertDatabaseMissing('cms_pages', ['id' => $page->id]);
    }

    // --- Tenant isolation: 404, never 403 ---

    public function test_tenant_cannot_show_another_tenants_page(): void
    {
        $page = $this->createPage($this->tenantB->id, 'foreign-page');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson("/api/tenant/v1/cms/pages/{$page->id}")
            ->assertNotFound();
    }

    public function test_tenant_cannot_update_another_tenants_page(): void
    {
        $page = $this->createPage($this->tenantB->id, 'foreign-page');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/pages/{$page->id}", [
                'en' => ['title' => 'Hijacked', 'slug' => 'hijacked'],
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('cms_page_translations', ['title' => 'Hijacked']);
    }

    public function test_tenant_cannot_delete_another_tenants_page(): void
    {
        $page = $this->createPage($this->tenantB->id, 'foreign-page');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/cms/pages/{$page->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('cms_pages', ['id' => $page->id]);
    }

    public function test_tenant_cannot_publish_another_tenants_page(): void
    {
        $page = $this->createPage($this->tenantB->id, 'foreign-page');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/publish")
            ->assertNotFound();

        $this->assertEquals(CmsPageStatus::DRAFT, $page->fresh()->status);
    }

    // --- Lifecycle (REQ-043-001) ---

    public function test_publish_moves_a_draft_to_published_and_stamps_published_at(): void
    {
        $page = $this->createPage($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/publish")
            ->assertOk();

        $fresh = $page->fresh();
        $this->assertEquals(CmsPageStatus::PUBLISHED, $fresh->status);
        $this->assertNotNull($fresh->published_at);
    }

    public function test_archive_moves_a_published_page_to_archived(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::PUBLISHED);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/archive")
            ->assertOk();

        $this->assertEquals(CmsPageStatus::ARCHIVED, $page->fresh()->status);
    }

    public function test_archived_page_cannot_jump_straight_back_to_published(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::ARCHIVED);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/cms/pages/{$page->id}/status", [
                'status' => CmsPageStatus::PUBLISHED->value,
            ])
            ->assertStatus(422);

        $this->assertEquals(CmsPageStatus::ARCHIVED, $page->fresh()->status);
    }

    public function test_archived_page_can_be_restored_to_draft(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::ARCHIVED);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/cms/pages/{$page->id}/status", [
                'status' => CmsPageStatus::DRAFT->value,
            ])
            ->assertOk();

        $this->assertEquals(CmsPageStatus::DRAFT, $page->fresh()->status);
    }

    public function test_publishing_an_already_published_page_is_idempotent(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::PUBLISHED);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/publish")
            ->assertOk();

        $this->assertEquals(CmsPageStatus::PUBLISHED, $page->fresh()->status);
    }

    public function test_status_transition_rejects_an_unknown_status(): void
    {
        $page = $this->createPage($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/cms/pages/{$page->id}/status", ['status' => 'deleted'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    // --- Slug uniqueness (per tenant, not global) ---

    public function test_slug_must_be_unique_within_a_tenant(): void
    {
        $this->createPage($this->tenantA->id, 'about-us');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_same_slug_is_allowed_across_different_tenants(): void
    {
        $this->createPage($this->tenantB->id, 'about-us');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload())
            ->assertCreated();

        $this->assertDatabaseHas('cms_pages', [
            'tenant_id' => $this->tenantA->id,
            'slug' => 'about-us',
        ]);
    }

    public function test_update_may_keep_its_own_slug(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/pages/{$page->id}", [
                'slug' => 'about-us',
                'en' => ['title' => 'About Us Revised', 'slug' => 'about-us'],
            ])
            ->assertOk();
    }

    /**
     * The public lookup matches a canonical slug OR any translated slug, so a
     * translated slug shared by two pages of one tenant would make the URL
     * resolve to an arbitrary one of them.
     */
    public function test_translated_slug_must_be_unique_within_a_tenant(): void
    {
        $this->createPage($this->tenantA->id, 'shipping-policy', CmsPageStatus::DRAFT, [
            'en' => ['title' => 'Shipping', 'slug' => 'policy-en'],
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload([
                'slug' => 'returns-policy',
                'en' => ['title' => 'Returns', 'slug' => 'policy-en'],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['en.slug']);
    }

    public function test_a_translated_slug_may_not_collide_with_another_pages_canonical_slug(): void
    {
        $this->createPage($this->tenantA->id, 'about-us');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload([
                'slug' => 'company',
                'en' => ['title' => 'Company', 'slug' => 'about-us'],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['en.slug']);
    }

    public function test_the_same_translated_slug_is_allowed_across_different_tenants(): void
    {
        $this->createPage($this->tenantB->id, 'shipping-policy', CmsPageStatus::DRAFT, [
            'en' => ['title' => 'Shipping', 'slug' => 'policy-en'],
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload([
                'slug' => 'returns-policy',
                'en' => ['title' => 'Returns', 'slug' => 'policy-en'],
            ]))
            ->assertCreated();
    }

    // --- Validation ---

    public function test_store_validates_required_fields(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['slug', 'en.title']);
    }

    public function test_store_rejects_a_non_kebab_case_slug(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages', $this->validPayload(['slug' => 'About Us!']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_translated_slug_is_derived_from_the_title_when_omitted(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            // Not `terms`: provisioning already gave the tenant a page under
            // that slug, and the uniqueness rule rejects a second one.
            ->postJson('/api/tenant/v1/cms/pages', [
                'slug' => 'shipping-terms',
                'en' => ['title' => 'Shipping Terms And Conditions'],
                'ar' => ['title' => 'الشروط والأحكام'],
            ])
            ->assertCreated();

        $this->assertDatabaseHas('cms_page_translations', [
            'locale' => 'en',
            'slug' => 'shipping-terms-and-conditions',
        ]);
    }

    // --- Auth and permissions ---

    public function test_tenant_endpoints_require_authentication(): void
    {
        $this->getJson('/api/tenant/v1/cms/pages')->assertUnauthorized();
        $this->postJson('/api/tenant/v1/cms/pages', $this->validPayload())->assertUnauthorized();
    }

    public function test_tenant_index_requires_the_show_permission(): void
    {
        $denied = $this->deniedTenantAdmin($this->tenantA);

        $this->actingAs($denied, 'tenant-api')
            ->getJson('/api/tenant/v1/cms/pages')
            ->assertForbidden();
    }

    public function test_tenant_publish_requires_the_publish_permission(): void
    {
        $page = $this->createPage($this->tenantA->id);
        $denied = $this->deniedTenantAdmin($this->tenantA);

        $this->actingAs($denied, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/publish")
            ->assertForbidden();
    }

    // --- 404 for missing records ---

    public function test_show_returns_404_for_a_missing_page(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/cms/pages/999999')
            ->assertNotFound();
    }

    public function test_publish_returns_404_for_a_missing_page(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/pages/999999/publish')
            ->assertNotFound();
    }
}
