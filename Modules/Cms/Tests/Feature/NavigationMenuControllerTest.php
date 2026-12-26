<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Category\App\Models\Category;
use Modules\Category\App\Models\CategoryTranslation;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Enums\NavigationMenuItemLinkType;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Models\NavigationMenuItem;
use Modules\Cms\App\Models\NavigationMenuRevision;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * REQ-043-003 — menu CRUD, ordered nested items, and link-target resolution
 * across page / category / external URL kinds.
 */
class NavigationMenuControllerTest extends CmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        NavigationMenu::withoutActiveScope()->whereIn('tenant_id', [$this->tenantA->id, $this->tenantB->id])
            ->where('location', 'header')->delete();
    }

    private function createCategory(int $tenantId, string $slug = 'shoes'): Category
    {
        $category = Category::create([
            'tenant_id' => $tenantId,
            'sort_order' => 0,
            'is_active' => 1,
        ]);

        CategoryTranslation::create([
            'category_id' => $category->id,
            'locale' => 'en',
            'name' => ucfirst($slug),
            'slug' => $slug,
        ]);

        return $category->fresh();
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'location' => 'header',
            'is_active' => 1,
            'en' => ['name' => 'Header Menu', 'slug' => 'header-menu'],
            'ar' => ['name' => 'قائمة الرأس', 'slug' => 'qaimat-alras'],
        ], $overrides);
    }

    public function test_public_menu_tree_uses_localized_labels_real_destinations_and_visibility(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::PUBLISHED, [
            'en' => ['title' => 'About us', 'slug' => 'about-us'],
            'ar' => ['title' => 'من نحن', 'slug' => 'من-نحن'],
        ]);
        $draft = $this->createPage($this->tenantA->id, 'not-live');
        $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson(
            '/api/tenant/v1/cms/navigation-menus',
            $this->validPayload(['location' => 'mobile', 'items' => [
                ['client_id' => 'parent', 'translations' => ['en' => ['label' => 'Parent'], 'ar' => ['label' => 'القائمة']]],
                [
                    'parent_client_id' => 'parent',
                    'translations' => ['en' => ['label' => 'About'], 'ar' => ['label' => 'حول']],
                    'entity_type' => (string) NavigationMenuItemLinkType::CMS_PAGE->value,
                    'entity_id' => $page->id,
                ],
                ['label' => 'Draft', 'entity_type' => NavigationMenuItemLinkType::CMS_PAGE->value, 'entity_id' => $draft->id],
            ]]),
        )->assertCreated();

        $this->guest($this->tenantA->id)->getJson('/api/user/v1/cms/navigation-menus', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('data.mobile.tree.0.label', 'القائمة')
            ->assertJsonPath('data.mobile.tree.0.children.0.label', 'حول')
            ->assertJsonPath('data.mobile.tree.0.children.0.href', '/page/'.rawurlencode('من-نحن').'?lang=ar')
            ->assertJsonPath('data.mobile.items.2.link_target', null)
            ->assertJsonCount(1, 'data.mobile.tree');
    }

    public function test_new_parent_cycles_and_numeric_string_foreign_targets_are_rejected(): void
    {
        $page = $this->createPage($this->tenantB->id, 'another-tenant');
        $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson(
            '/api/tenant/v1/cms/navigation-menus',
            $this->validPayload(['items' => [
                ['label' => 'A', 'client_id' => 'a', 'parent_client_id' => 'b'],
                ['label' => 'B', 'client_id' => 'b', 'parent_client_id' => 'a'],
            ]]),
        )->assertUnprocessable();
        $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson(
            '/api/tenant/v1/cms/navigation-menus',
            $this->validPayload(['items' => [
                ['label' => 'Foreign target', 'entity_type' => (string) NavigationMenuItemLinkType::CMS_PAGE->value, 'entity_id' => $page->id],
            ]]),
        )->assertUnprocessable();
    }

    public function test_revisioned_menu_edits_keep_the_published_tree_until_explicit_publish(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Original', 'url' => '/shop'],
        ]);
        $publicUrl = '/api/user/v1/cms/navigation-menus/footer';
        $tenantUrl = "/api/tenant/v1/cms/navigation-menus/{$menu->id}";
        $this->guest($this->tenantA->id)->getJson($publicUrl)->assertJsonPath('data.tree.0.label', 'Original');

        $this->actingAs($this->tenantAdminA, 'tenant-api')->putJson($tenantUrl, [
            'revision' => 0,
            'items' => [['label' => 'Updated', 'url' => '/shop']],
        ])->assertOk();
        $this->guest($this->tenantA->id)->getJson($publicUrl)->assertJsonPath('data.tree.0.label', 'Original');

        $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson($tenantUrl.'/publish', ['revision' => 0])
            ->assertConflict();
        $this->postJson($tenantUrl.'/publish', ['revision' => $menu->fresh()->revision])->assertOk();
        $this->guest($this->tenantA->id)->getJson($publicUrl)->assertJsonPath('data.tree.0.label', 'Updated');

        $current = $menu->fresh();
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson($tenantUrl, ['revision' => $current->revision, 'is_active' => 0])->assertOk();
        $this->guest($this->tenantA->id)->getJson($publicUrl)->assertNotFound();
        $this->assertSame($current->revision, $menu->fresh()->revision);
        $this->assertSame($current->published_revision_id, $menu->fresh()->published_revision_id);
    }

    // --- Tenant CRUD ---

    public function test_tenant_store_creates_a_menu_with_ordered_items(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::PUBLISHED);
        $category = $this->createCategory($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload([
                'items' => [
                    ['label' => 'Blog', 'url' => 'https://example.test/blog', 'sort_order' => 2],
                    ['label' => 'About', 'entity_type' => NavigationMenuItemLinkType::CMS_PAGE->value, 'entity_id' => $page->id, 'sort_order' => 0],
                    ['label' => 'Shoes', 'entity_type' => NavigationMenuItemLinkType::CATEGORY->value, 'entity_id' => $category->id, 'sort_order' => 1],
                ],
            ]))
            ->assertCreated();

        $this->assertDatabaseHas('navigation_menus', [
            'tenant_id' => $this->tenantA->id,
            'location' => 'header',
        ]);
        $this->assertDatabaseCount('navigation_menu_items', 3);
    }

    public function test_tenant_store_ignores_body_tenant_id(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload([
                'tenant_id' => $this->tenantB->id,
            ]))
            ->assertCreated();

        // Provisioning gives every tenant a main menu, so tenant B has one of
        // its own; the menu created here must not be among them.
        $this->assertDatabaseMissing('navigation_menus', [
            'tenant_id' => $this->tenantB->id,
            'location' => 'header',
        ]);
    }

    public function test_tenant_index_lists_only_own_menus(): void
    {
        $this->createMenu($this->tenantA->id, 'footer');
        $this->createMenu($this->tenantB->id, 'header');

        $locations = array_column(
            $this->actingAs($this->tenantAdminA, 'tenant-api')
                ->getJson('/api/tenant/v1/cms/navigation-menus')
                ->assertOk()
                ->json('data.data'),
            'location'
        );

        // `main` is the provisioned default; `footer` is this case's own.
        $this->assertContains('footer', $locations);
        $this->assertNotContains('header', $locations);
    }

    public function test_tenant_show_returns_items_in_configured_order(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Third', 'url' => 'https://example.test/3', 'sort_order' => 3],
            ['label' => 'First', 'url' => 'https://example.test/1', 'sort_order' => 1],
            ['label' => 'Second', 'url' => 'https://example.test/2', 'sort_order' => 2],
        ]);

        $labels = array_column(
            $this->actingAs($this->tenantAdminA, 'tenant-api')
                ->getJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}")
                ->assertOk()
                ->json('data.items'),
            'label'
        );

        $this->assertEquals(['First', 'Second', 'Third'], $labels);
    }

    public function test_tenant_destroy_deletes_own_menu_and_its_items(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Item', 'url' => 'https://example.test/i', 'sort_order' => 0],
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}")
            ->assertOk();

        $this->assertDatabaseMissing('navigation_menus', ['id' => $menu->id]);
        $this->assertDatabaseCount('navigation_menu_items', 0);
    }

    public function test_tenant_toggle_is_active_flips_the_flag(): void
    {
        $menu = $this->createMenu($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}/toggle-is-active")
            ->assertOk();

        $this->assertEquals(0, $menu->fresh()->is_active);
    }

    // --- Item sync semantics ---

    public function test_update_replaces_the_item_set_when_items_are_supplied(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Old One', 'url' => 'https://example.test/old1', 'sort_order' => 0],
            ['label' => 'Old Two', 'url' => 'https://example.test/old2', 'sort_order' => 1],
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}", [
                'items' => [
                    ['label' => 'Only One', 'url' => 'https://example.test/new', 'sort_order' => 0],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseCount('navigation_menu_items', 1);
        $this->assertDatabaseHas('navigation_menu_items', ['label' => 'Only One']);
    }

    public function test_update_leaves_items_untouched_when_the_key_is_absent(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Kept', 'url' => 'https://example.test/kept', 'sort_order' => 0],
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}", [
                'en' => ['name' => 'Renamed Menu', 'slug' => 'renamed-menu'],
            ])
            ->assertOk();

        $this->assertDatabaseHas('navigation_menu_items', ['label' => 'Kept']);
    }

    public function test_update_can_edit_an_existing_item_by_id(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Before', 'url' => 'https://example.test/x', 'sort_order' => 0],
        ]);
        $itemId = $menu->items()->first()->id;

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}", [
                'items' => [
                    ['id' => $itemId, 'label' => 'After', 'url' => 'https://example.test/x', 'sort_order' => 0],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('navigation_menu_items', ['id' => $itemId, 'label' => 'After']);
        $this->assertDatabaseCount('navigation_menu_items', 1);
    }

    public function test_update_cannot_adopt_an_item_from_another_menu(): void
    {
        $foreignMenu = $this->createMenu($this->tenantB->id, 'footer', [
            ['label' => 'Foreign', 'url' => 'https://example.test/f', 'sort_order' => 0],
        ]);
        $foreignItemId = $foreignMenu->items()->first()->id;

        $menu = $this->createMenu($this->tenantA->id, 'header');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}", [
                'items' => [
                    ['id' => $foreignItemId, 'label' => 'Hijacked', 'url' => 'https://example.test/h', 'sort_order' => 0],
                ],
            ])
            ->assertOk();

        // The foreign item is untouched; a new item was created instead.
        $this->assertDatabaseHas('navigation_menu_items', [
            'id' => $foreignItemId,
            'label' => 'Foreign',
            'navigation_menu_id' => $foreignMenu->id,
        ]);
        $this->assertDatabaseHas('navigation_menu_items', [
            'label' => 'Hijacked',
            'navigation_menu_id' => $menu->id,
        ]);
    }

    // --- Link ownership (tenant isolation on link targets) ---

    public function test_items_cannot_link_to_another_tenants_page(): void
    {
        $foreignPage = $this->createPage($this->tenantB->id, 'foreign-page', CmsPageStatus::PUBLISHED);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload([
                'items' => [
                    ['label' => 'Leak', 'entity_type' => NavigationMenuItemLinkType::CMS_PAGE->value, 'entity_id' => $foreignPage->id],
                ],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.entity_id']);
    }

    public function test_items_cannot_link_to_a_nonexistent_entity(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload([
                'items' => [
                    ['label' => 'Ghost', 'entity_type' => NavigationMenuItemLinkType::CATEGORY->value, 'entity_id' => 999999],
                ],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.entity_id']);
    }

    public function test_items_reject_an_unknown_entity_type(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload([
                'items' => [
                    ['label' => 'Weird', 'entity_type' => 99, 'entity_id' => 1],
                ],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.entity_type']);
    }

    // --- Public read and link resolution (REQ-043-003) ---

    public function test_guest_reads_a_menu_with_ordered_and_resolved_items(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::PUBLISHED);
        $category = $this->createCategory($this->tenantA->id, 'shoes');

        $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Blog', 'url' => 'https://example.test/blog', 'sort_order' => 2],
            ['label' => 'About', 'entity_type' => NavigationMenuItemLinkType::CMS_PAGE->value, 'entity_id' => $page->id, 'sort_order' => 0],
            ['label' => 'Shoes', 'entity_type' => NavigationMenuItemLinkType::CATEGORY->value, 'entity_id' => $category->id, 'sort_order' => 1],
        ]);

        $items = $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertOk()
            ->json('data.items');

        $this->assertEquals(['About', 'Shoes', 'Blog'], array_column($items, 'label'));

        $this->assertEquals(NavigationMenuItemLinkType::CMS_PAGE->value, $items[0]['link_type']);
        $this->assertEquals('about-us', $items[0]['link_target']);

        $this->assertEquals(NavigationMenuItemLinkType::CATEGORY->value, $items[1]['link_type']);
        $this->assertEquals('shoes', $items[1]['link_target']);

        $this->assertEquals(NavigationMenuItemLinkType::EXTERNAL->value, $items[2]['link_type']);
        $this->assertEquals('https://example.test/blog', $items[2]['link_target']);
    }

    public function test_a_deleted_link_target_resolves_to_null_without_breaking_the_menu(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::PUBLISHED);

        $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'About', 'entity_type' => NavigationMenuItemLinkType::CMS_PAGE->value, 'entity_id' => $page->id, 'sort_order' => 0],
        ]);

        $page->delete();

        $items = $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertOk()
            ->json('data.items');

        $this->assertCount(1, $items);
        $this->assertNull($items[0]['link_target']);
    }

    /**
     * The public route is guard-free, so a tenant-admin token can reach it.
     * Item visibility must not depend on the guard-conditional ActiveScope,
     * or that request would load deactivated items and cache them under the
     * shared public key for every subsequent guest.
     */
    public function test_a_tenant_token_on_the_public_route_cannot_leak_inactive_items(): void
    {
        $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Live', 'url' => 'https://example.test/live', 'sort_order' => 0],
            ['label' => 'Hidden', 'url' => 'https://example.test/hidden', 'sort_order' => 1, 'is_active' => 0],
        ]);

        $primed = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertOk()
            ->json('data.items');

        $this->assertEquals(['Live'], array_column($primed, 'label'));

        $items = $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertOk()
            ->json('data.items');

        $this->assertEquals(['Live'], array_column($items, 'label'));
    }

    /**
     * Write-time validation rejects foreign link targets, but an id can go
     * stale. A menu item pointing outside its own tenant must resolve to
     * null rather than render that tenant's slug.
     */
    public function test_a_link_target_in_another_tenant_resolves_to_null(): void
    {
        $foreignPage = $this->createPage($this->tenantB->id, 'secret-policy', CmsPageStatus::PUBLISHED);

        $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Leak', 'entity_type' => NavigationMenuItemLinkType::CMS_PAGE->value, 'entity_id' => $foreignPage->id, 'sort_order' => 0],
        ]);

        $items = $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertOk()
            ->json('data.items');

        $this->assertNull($items[0]['link_target']);
    }

    public function test_guest_cannot_read_an_inactive_menu(): void
    {
        $this->createMenu($this->tenantA->id, 'footer', [], isActive: 0);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertNotFound();
    }

    public function test_guest_cannot_read_another_tenants_menu(): void
    {
        $this->createMenu($this->tenantB->id, 'footer');

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertNotFound();
    }

    public function test_menu_writes_invalidate_the_public_cache(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'Original', 'url' => 'https://example.test/o', 'sort_order' => 0],
        ]);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertJsonPath('data.items.0.label', 'Original');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}", [
                'items' => [
                    ['label' => 'Replaced', 'url' => 'https://example.test/r', 'sort_order' => 0],
                ],
            ])
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertOk()
            ->assertJsonPath('data.items.0.label', 'Replaced');
    }

    // --- Location uniqueness, auth, permissions ---

    public function test_location_must_be_unique_within_a_tenant(): void
    {
        $this->createMenu($this->tenantA->id, 'header');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['location']);
    }

    public function test_same_location_is_allowed_across_different_tenants(): void
    {
        $this->createMenu($this->tenantB->id, 'header');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload())
            ->assertCreated();
    }

    public function test_tenant_cannot_update_another_tenants_menu(): void
    {
        $menu = $this->createMenu($this->tenantB->id, 'header');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/navigation-menus/{$menu->id}", [
                'en' => ['name' => 'Hijacked', 'slug' => 'hijacked'],
            ])
            ->assertNotFound();
    }

    public function test_tenant_endpoints_require_authentication(): void
    {
        $this->getJson('/api/tenant/v1/cms/navigation-menus')->assertUnauthorized();
    }

    public function test_tenant_store_requires_the_create_permission(): void
    {
        $denied = $this->deniedTenantAdmin($this->tenantA);

        $this->actingAs($denied, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload())
            ->assertForbidden();
    }

    // --- Admin moderation ---

    public function test_admin_moderation_deactivates_a_menu(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson("/api/admin/v1/cms/navigation-menus/{$menu->id}/moderate")
            ->assertOk();

        $this->assertEquals(0, $menu->fresh()->is_active);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertNotFound();
    }

    public function test_guest_reads_item_labels_in_the_request_locale(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'كل المنتجات', 'url' => '/shop', 'sort_order' => 0],
            ['label' => 'Untranslated', 'url' => '/journal', 'sort_order' => 1],
        ]);
        $item = $menu->items()->where('url', '/shop')->first();
        $item->translations()->createMany([
            ['locale' => 'en', 'label' => 'All products'],
            ['locale' => 'ar', 'label' => 'كل المنتجات'],
        ]);

        $english = $this->guest($this->tenantA->id)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertOk()
            ->json('data.items');
        $this->assertEquals(['All products', 'Untranslated'], array_column($english, 'label'));
        $this->assertEquals(['en', null], array_column($english, 'label_locale'));

        // Served from the shared public cache: the label still follows the locale.
        $arabic = $this->guest($this->tenantA->id)
            ->withHeader('Accept-Language', 'ar')
            ->getJson('/api/user/v1/cms/navigation-menus/footer')
            ->assertOk()
            ->json('data.items');
        $this->assertEquals(['كل المنتجات', 'Untranslated'], array_column($arabic, 'label'));
    }

    public function test_translation_migration_backfills_only_untouched_seeded_labels(): void
    {
        $menu = $this->createMenu($this->tenantA->id, 'footer', [
            ['label' => 'كل المنتجات', 'url' => '/shop', 'sort_order' => 0],
            ['label' => 'Our brands', 'url' => '/brands', 'sort_order' => 1],
        ]);
        $seeded = $menu->items()->where('url', '/shop')->first();
        $edited = $menu->items()->where('url', '/brands')->first();

        $migration = require module_path('Cms', 'Database/migrations/2026_11_20_100105_create_navigation_menu_item_translations_table.php');
        $migration->up();
        $migration->up(); // idempotent: table exists, rows are not duplicated

        $this->assertDatabaseHas('navigation_menu_item_translations', ['navigation_menu_item_id' => $seeded->id, 'locale' => 'en', 'label' => 'All products']);
        $this->assertDatabaseHas('navigation_menu_item_translations', ['navigation_menu_item_id' => $seeded->id, 'locale' => 'ar', 'label' => 'كل المنتجات']);
        $this->assertDatabaseCount('navigation_menu_item_translations', 2);
        $this->assertDatabaseMissing('navigation_menu_item_translations', ['navigation_menu_item_id' => $edited->id]);
    }

    public function test_item_url_is_rejected_even_when_another_field_also_fails(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload([
                'location' => 'Not A Key!',
                'items' => [
                    ['label' => 'Bad', 'url' => 'javascript:alert(1)', 'sort_order' => 0],
                    ['label' => 'Smuggled', 'url' => '//evil.example', 'sort_order' => 1],
                    ['label' => 'Fine', 'url' => '/page/sale', 'sort_order' => 2],
                ],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['location', 'items.0.url', 'items.1.url'])
            ->assertJsonMissingValidationErrors(['items.2.url']);
    }

    public function test_item_cannot_carry_both_an_entity_and_a_url(): void
    {
        $page = $this->createPage($this->tenantA->id, 'about-us', CmsPageStatus::PUBLISHED);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/navigation-menus', $this->validPayload([
                'items' => [[
                    'label' => 'About',
                    'url' => '/page/about',
                    'entity_type' => NavigationMenuItemLinkType::CMS_PAGE->value,
                    'entity_id' => $page->id,
                ]],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.url']);
    }

    public static function requiredRecords(): array
    {
        return [[NavigationMenuRevision::class], [NavigationMenuItem::class]];
    }

    #[DataProvider('requiredRecords')]
    public function test_rejected_menu_records_roll_back_the_parent(string $model): void
    {
        $model::creating(static fn () => false);
        $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson('/api/tenant/v1/cms/navigation-menus',
            $this->validPayload(['items' => [['label' => 'Shop', 'url' => '/products']]]))->assertServerError();

        self::assertFalse(NavigationMenu::withoutActiveScope()->where('tenant_id', $this->tenantA->id)
            ->where('location', 'header')->exists());
    }

    public function test_root_items_do_not_need_a_second_write_to_clear_their_parent(): void
    {
        $items = array_map(fn (int $id) => ['label' => 'Section '.$id, 'url' => '/products'], range(1, 5));
        DB::enableQueryLog();
        try {
            $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson('/api/tenant/v1/cms/navigation-menus',
                $this->validPayload(['items' => $items]))->assertCreated();
            $writes = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with(
                strtolower(str_replace(['"', chr(96)], '', $q['query'])), 'update navigation_menu_items set'));
            self::assertCount(0, $writes);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
