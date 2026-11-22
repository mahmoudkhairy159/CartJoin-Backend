<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Category\App\Models\Category;
use Modules\Category\App\Models\CategoryTranslation;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Models\StorefrontDesign;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\Database\Factories\TenantAdminFactory;
use Tests\TestCase;

/**
 * REQ-073-001 — StorefrontSettings service: one row per tenant, safely
 * upserted and updated. REQ-073-002 — home_config persists the tenant layout.
 *
 * Tests the service directly; the HTTP surface is exercised in TenantLeakTest
 * (Phase 7) once routes/controllers exist.
 */
class StorefrontSettingsTest extends TestCase
{
    use RefreshDatabase;

    private StorefrontSettingsServiceInterface $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(StorefrontSettingsServiceInterface::class);
    }

    public function test_get_upserts_a_default_row_per_tenant(): void
    {
        $tenant = $this->createTenant('SEED_A');

        $settings = $this->service->get($tenant->id);

        $this->assertInstanceOf(StorefrontSettings::class, $settings);
        $this->assertSame($tenant->id, $settings->tenant_id);
        $this->assertDatabaseHas('storefront_settings', ['tenant_id' => $tenant->id]);
    }

    public function test_get_is_idempotent_one_row_per_tenant(): void
    {
        $tenant = $this->createTenant('SEED_B');

        $this->service->get($tenant->id);
        $this->service->get($tenant->id);
        $this->service->get($tenant->id);

        $this->assertSame(
            1,
            StorefrontSettings::where('tenant_id', $tenant->id)->count(),
            'Each tenant must have exactly one settings row.',
        );
    }

    public function test_update_persists_fields_including_home_config(): void
    {
        $tenant = $this->createTenant('SEED_C');

        $this->service->update([
            'maintenance_mode' => true,
            'maintenance_message' => 'Back soon!',
            'announcement_bar_enabled' => true,
            'announcement_bar_text' => 'Sale!',
            'home_config' => [
                'sections' => [
                    ['type' => 'banner_placement', 'placement' => 'homepage_hero'],
                    ['type' => 'featured_category', 'category_id' => 12, 'limit' => 8],
                ],
            ],
        ], $tenant->id);

        $settings = $this->service->get($tenant->id);

        $this->assertSame(1, (int) $settings->maintenance_mode);
        $this->assertSame('Back soon!', $settings->maintenance_message);
        $this->assertSame('Sale!', $settings->announcement_bar_text);
        $this->assertIsArray($settings->home_config);
        $this->assertSame('banner_placement', $settings->home_config['sections'][0]['type']);
        $this->assertSame(12, $settings->home_config['sections'][1]['category_id']);
    }

    public function test_update_never_affects_another_tenant(): void
    {
        $tenantA = $this->createTenant('SEED_D');
        $tenantB = $this->createTenant('SEED_E');

        $this->service->update(['maintenance_message' => 'A maintenance'], $tenantA->id);
        $this->service->update(['maintenance_message' => 'B maintenance'], $tenantB->id);

        $this->assertSame('A maintenance', $this->service->get($tenantA->id)->maintenance_message);
        $this->assertSame('B maintenance', $this->service->get($tenantB->id)->maintenance_message);
    }

    public function test_announcement_targets_round_trip_and_expiry_is_applied_to_a_warm_home_page(): void
    {
        $tenant = $this->createTenant('ANNOUNCEMENTS');
        $headers = ['X-Tenant-ID' => (string) $tenant->id];
        $start = now()->startOfSecond();
        $this->travelTo($start);
        $expiry = $start->copy()->addMinute();

        $this->getJson('/api/user/v1/storefront/settings', $headers)
            ->assertOk()
            ->assertJsonPath('data.announcement_bar.pages', [])
            ->assertJsonPath('data.announcement_bar.expires_at', null);

        $this->service->update([
            'announcement_bar_enabled' => true,
            'announcement_bar_text' => 'Shop this week',
            'announcement_bar_url' => '/shop',
            'announcement_bar_pages' => ['home', 'product'],
            'announcement_bar_expires_at' => $expiry->copy()->setTimezone('+02:00')->toIso8601String(),
        ], $tenant->id);

        $settings = $this->service->get($tenant->id);
        $this->assertSame(['home', 'product'], $settings->announcement_bar_pages);
        $this->assertSame($expiry->toIso8601String(), $settings->announcement_bar_expires_at->toIso8601String());

        $this->getJson('/api/user/v1/storefront/home', $headers)
            ->assertOk()
            ->assertJsonPath('data.settings.announcement_bar.enabled', true)
            ->assertJsonPath('data.settings.announcement_bar.pages', ['home', 'product']);

        $this->travelTo($expiry);

        $this->getJson('/api/user/v1/storefront/home', $headers)
            ->assertOk()
            ->assertJsonPath('data.settings.announcement_bar.enabled', false)
            ->assertJsonPath('data.settings.announcement_bar.text', null);

        $this->getJson('/api/user/v1/storefront/settings', $headers)
            ->assertOk()
            ->assertJsonPath('data.announcement_bar.enabled', false)
            ->assertJsonPath('data.announcement_bar.url', null)
            ->assertJsonPath('data.announcement_bar.expires_at', $expiry->toIso8601String());

        $this->travelBack();
    }

    public function test_public_branding_uses_the_saved_urls_and_can_be_cleared(): void
    {
        $tenant = $this->createTenant('BRANDING');
        $settings = $this->service->update([
            'logo' => 'https://assets.example.test/logo.png',
            'favicon' => 'https://assets.example.test/favicon.png',
        ], $tenant->id);

        $this->assertSame('https://assets.example.test/logo.png', $settings->logo_url);
        $this->assertSame('https://assets.example.test/favicon.png', $settings->favicon_url);

        $settings = $this->service->update(['favicon' => null], $tenant->id);

        $this->assertNull($settings->favicon_url);
        $this->assertSame('https://assets.example.test/logo.png', $settings->logo_url);
    }

    public function test_update_strips_body_supplied_tenant_id(): void
    {
        $tenant = $this->createTenant('SEED_F');
        $other = $this->createTenant('SEED_G');

        // A malicious payload tries to retarget the write at $other.
        $this->service->update([
            'tenant_id' => $other->id,
            'maintenance_message' => 'hijack attempt',
        ], $tenant->id);

        $this->assertSame('hijack attempt', $this->service->get($tenant->id)->maintenance_message);
        $this->assertNull($this->service->get($other->id)->maintenance_message);
        $this->assertSame(1, StorefrontSettings::where('tenant_id', $other->id)->count());
    }

    public function test_update_works_when_no_row_exists_yet(): void
    {
        $tenant = $this->createTenant('SEED_H');

        $settings = $this->service->update(['maintenance_mode' => true], $tenant->id);

        $this->assertSame(1, (int) $settings->maintenance_mode);
        $this->assertDatabaseHas('storefront_settings', [
            'tenant_id' => $tenant->id,
            'maintenance_mode' => 1,
        ]);
    }

    public function test_home_editor_can_search_only_active_categories_in_its_tenant(): void
    {
        $tenant = $this->createTenant('HOME_CAT_A');
        $otherTenant = $this->createTenant('HOME_CAT_B');
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['storefront.home.manage'],
        ]);
        $editor = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);

        foreach ([
            [$tenant->id, 'Accessories', 1],
            [$tenant->id, 'Accessories inactive', 0],
            [$otherTenant->id, 'Accessories in another store', 1],
            [$tenant->id, 'Clothing', 1],
        ] as [$tenantId, $name, $active]) {
            $category = Category::create(['tenant_id' => $tenantId, 'sort_order' => 0, 'is_active' => $active]);
            CategoryTranslation::create([
                'category_id' => $category->id,
                'locale' => 'en',
                'name' => $name,
                'slug' => 'home-category-'.$category->id,
            ]);
        }

        $this->actingAs($editor, 'tenant-api')
            ->getJson('/api/tenant/v1/storefront/home-config/categories?search=Accessories')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.name', 'Accessories');
    }

    public function test_home_editor_can_save_a_valid_layout(): void
    {
        $tenant = $this->createTenant('HOME_EDIT');
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['storefront.home.manage'],
        ]);
        $editor = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $url = '/api/tenant/v1/storefront/home-config';
        $layout = ['sections' => [['type' => 'featured_products', 'limit' => 12]]];

        $this->actingAs($editor, 'tenant-api')
            ->putJson($url, ['home_config' => $layout])
            ->assertOk()
            ->assertJsonPath('data.home_config.sections', $layout['sections']);
    }

    public function test_custom_home_layout_comes_only_from_the_published_design(): void
    {
        $tenant = $this->createTenant('PUBLISHED_HOME');
        $other = $this->createTenant('OTHER_PUBLISHED_HOME');
        $legacy = ['sections' => [['type' => 'featured_products', 'label' => 'Legacy preview']]];
        $published = ['home_config' => ['sections' => [
            ['type' => 'featured_products', 'label' => 'Published first'],
            ['type' => 'banner_placement', 'placement' => 'homepage_promo'],
        ]]];
        $this->service->update(['home_config' => $legacy], $tenant->id);
        $design = StorefrontDesign::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $design->update(['draft' => $published]);
        $path = '/api/user/v1/storefront/home';
        $headers = ['X-Tenant-ID' => (string) $tenant->id];
        $this->getJson($path, $headers)->assertOk()
            ->assertJsonPath('data.uses_custom_layout', false)
            ->assertJsonPath('data.sections.0.label', 'Legacy preview');

        $design->update(['published' => $published]);
        $this->getJson($path, $headers)->assertOk()
            ->assertJsonPath('data.uses_custom_layout', true)
            ->assertJsonPath('data.sections.0.label', 'Published first')
            ->assertJsonPath('data.sections.1.placement', 'homepage_promo')
            ->assertJsonPath('data.settings.design.home_config', $published['home_config']);
        $this->getJson($path, ['X-Tenant-ID' => (string) $other->id])->assertOk()->assertJsonPath('data.uses_custom_layout', false);
    }

    public function test_general_settings_permission_alone_cannot_write_home_config(): void
    {
        $tenant = $this->createTenant('HOME_ACL');
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['storefront.settings.manage'],
        ]);
        $editor = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $url = '/api/tenant/v1/storefront/settings';
        $layout = ['sections' => [['type' => 'featured_products', 'limit' => 12]]];

        $this->actingAs($editor, 'tenant-api')
            ->putJson($url, ['home_config' => $layout])
            ->assertForbidden()
            ->assertJsonPath('statusCode', 403);
        $this->putJson($url, ['home_config' => null])->assertForbidden();
        $this->assertNull($this->service->get($tenant->id)->home_config);
        $this->putJson($url, ['announcement_bar_enabled' => true])->assertOk();
    }

    public function test_both_layout_paths_validate_the_section_structure_and_tenant_catalog(): void
    {
        $tenant = $this->createTenant('HOME_RULES');
        $other = $this->createTenant('HOME_FOREIGN');
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['storefront.settings.manage', 'storefront.home.manage'],
        ]);
        $editor = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $active = Category::create(['tenant_id' => $tenant->id, 'sort_order' => 0, 'is_active' => 1]);
        $inactive = Category::create(['tenant_id' => $tenant->id, 'sort_order' => 0, 'is_active' => 0]);
        $foreign = Category::create(['tenant_id' => $other->id, 'sort_order' => 0, 'is_active' => 1]);
        $layout = ['sections' => [
            ['type' => 'banner_placement', 'placement' => 'homepage_hero'],
            ['type' => 'featured_category', 'category_id' => $active->id],
            ['type' => 'featured_products', 'limit' => 12],
        ]];

        $this->actingAs($editor, 'tenant-api');
        foreach (['settings', 'home-config'] as $path) {
            $url = '/api/tenant/v1/storefront/'.$path;
            $this->putJson($url, ['home_config' => $layout])->assertOk()->assertJsonPath('data.home_config', $layout);

            foreach ([
                [['type' => 'featured_category'], 'category_id'],
                [['type' => 'featured_category', 'category_id' => $inactive->id], 'category_id'],
                [['type' => 'featured_category', 'category_id' => $foreign->id], 'category_id'],
                [['type' => 'banner_placement'], 'placement'],
                [['type' => 'banner_placement', 'placement' => 'product_page_side'], 'placement'],
                [['type' => 'featured_products', 'limit' => 49], 'limit'],
            ] as [$invalid, $field]) {
                $this->putJson($url, ['home_config' => ['sections' => [$invalid]]])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors('home_config.sections.0.'.$field);
            }
        }

        $this->assertSame($layout, $this->service->get($tenant->id)->home_config);
    }

    private function createTenant(string $code): Tenant
    {
        return Tenant::create([
            'code' => $code,
            'email' => strtolower($code).'@example.test',
            // `tenants.phone` is unique — a fixed number collides the moment
            // a case creates a second tenant.
            'phone' => '+9665'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'is_active' => 1,
        ]);
    }
}
