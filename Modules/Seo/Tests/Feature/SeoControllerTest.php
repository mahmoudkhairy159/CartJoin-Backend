<?php

declare(strict_types=1);

namespace Modules\Seo\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Category\App\Models\Category;
use Modules\Category\App\Models\CategoryTranslation;
use Modules\Tenant\Database\Factories\TenantFactory;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\Database\Factories\TenantAdminFactory;
use Tests\TestCase;

final class SeoControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_seo_routes_are_wired_with_names(): void
    {
        $this->assertTrue(Route::has('tenant-api.seo.redirects.index'));
        $this->assertTrue(Route::has('tenant-api.seo.redirects.store'));
        $this->assertTrue(Route::has('tenant-api.seo.redirects.update'));
        $this->assertTrue(Route::has('tenant-api.seo.redirects.destroy'));
        $this->assertTrue(Route::has('tenant-api.seo.meta.entities'));
        $this->assertTrue(Route::has('tenant-api.seo.meta.show'));
        $this->assertTrue(Route::has('tenant-api.seo.meta.update'));
        $this->assertTrue(Route::has('tenant-api.seo.settings.show'));
        $this->assertTrue(Route::has('tenant-api.seo.settings.update'));
        $this->assertTrue(Route::has('tenant-api.seo.sitemap.regenerate'));
    }

    public function test_admin_seo_routes_are_wired_with_names(): void
    {
        $this->assertTrue(Route::has('admin-api.seo.redirects.index'));
        $this->assertTrue(Route::has('admin-api.seo.redirects.show'));
        $this->assertTrue(Route::has('admin-api.seo.meta.index'));
    }

    public function test_public_seo_routes_are_wired_with_names(): void
    {
        $this->assertTrue(Route::has('seo.sitemap.index'));
        $this->assertTrue(Route::has('seo.sitemap.type'));
        $this->assertTrue(Route::has('seo.robots'));
    }

    public function test_tenant_redirect_index_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/seo/redirects')->assertUnauthorized();
    }

    public function test_meta_entity_picker_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/seo/meta/entities/category')->assertUnauthorized();
    }

    public function test_meta_manager_can_search_own_records_and_cannot_access_other_tenant_records(): void
    {
        $tenant = TenantFactory::new()->create();
        $otherTenant = TenantFactory::new()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['seo.meta.manage'],
        ]);
        $editor = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $ownCategory = $this->createCategory($tenant->id, 'Accessories');
        $foreignCategory = $this->createCategory($otherTenant->id, 'Accessories elsewhere');
        $this->createCategory($tenant->id, 'Clothing');
        $this->actingAs($editor, 'tenant-api');

        $this->getJson('/api/tenant/v1/seo/meta/entities/category?search=Accessories&per_page=5')
            ->assertOk()
            ->assertJsonPath('data.data', [['id' => $ownCategory->id, 'name' => 'Accessories']])
            ->assertJsonPath('data.pagination.per_page', 5);

        $this->getJson('/api/tenant/v1/seo/meta/category/'.$ownCategory->id)->assertOk();
        $this->getJson('/api/tenant/v1/seo/meta/category/'.$foreignCategory->id)->assertNotFound();
        $this->getJson('/api/tenant/v1/seo/meta/entities/unknown?per_page=0')->assertNotFound();
        $this->getJson('/api/tenant/v1/seo/meta/category/'.$foreignCategory->id.'?locale[]=ar')->assertNotFound();
        $this->getJson('/api/tenant/v1/seo/meta/category/'.$ownCategory->id.'?locale[]=ar')->assertUnprocessable();
        $this->getJson('/api/tenant/v1/seo/meta/entities/category?search[]=bad&page=0&perPage=wrong')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page', 'search']);
        $this->getJson('/api/tenant/v1/seo/meta/entities/category?perPage=2')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 2);
        $this->putJson('/api/tenant/v1/seo/meta/category/'.$foreignCategory->id, ['title' => 'Foreign'])
            ->assertNotFound();
    }

    public function test_admin_seo_index_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/seo/redirects')->assertUnauthorized();
    }

    public function test_localized_meta_overrides_can_be_saved_and_cleared_independently(): void
    {
        $tenant = TenantFactory::new()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['seo.meta.manage'],
        ]);
        $editor = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $category = $this->createCategory($tenant->id, 'Accessories');
        CategoryTranslation::create([
            'category_id' => $category->id,
            'locale' => 'ar',
            'name' => 'إكسسوارات',
            'slug' => 'seo-category-ar-'.$category->id,
        ]);
        $url = '/api/tenant/v1/seo/meta/category/'.$category->id;
        $this->actingAs($editor, 'tenant-api');

        $this->putJson($url.'?locale=en', ['title' => 'English SEO title'])
            ->assertOk()->assertJsonPath('data.title', 'English SEO title');
        $this->putJson($url.'?locale=ar', ['title' => 'عنوان البحث العربي'])
            ->assertOk()
            ->assertJsonPath('data.title', 'عنوان البحث العربي')
            ->assertJsonPath('data.public_url', fn (string $url): bool => str_ends_with($url, '/shop?categoryId='.$category->id.'&lang=ar'));
        $this->getJson($url.'?locale=en')
            ->assertOk()->assertJsonPath('data.overrides.title', 'English SEO title');
        $this->putJson($url.'?locale=ar', ['title' => null])
            ->assertOk()
            ->assertJsonPath('data.overrides.title', null)
            ->assertJsonPath('data.title', 'إكسسوارات');
        $this->getJson($url.'?locale=en')
            ->assertOk()->assertJsonPath('data.title', 'English SEO title');
        $category->update(['is_active' => 0]);
        $this->getJson($url.'?locale=ar')
            ->assertOk()->assertJsonPath('data.public_url', null);
    }

    public function test_tenant_settings_store_requires_authentication(): void
    {
        $this->putJson('/api/tenant/v1/seo/settings', [])->assertUnauthorized();
    }

    public function test_seo_settings_clear_nullable_values_and_preserve_omitted_preferences(): void
    {
        $tenant = TenantFactory::new()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['seo.settings.manage'],
        ]);
        $editor = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $url = '/api/tenant/v1/seo/settings';
        $this->actingAs($editor, 'tenant-api')->putJson($url, [
            'seo_robots_custom' => "User-agent: *\nDisallow: /private",
            'seo_noindex_out_of_stock' => true,
            'seo_sitemap_change_frequency' => 'daily',
        ])->assertOk();

        $this->putJson($url, ['seo_robots_custom' => null])
            ->assertOk()
            ->assertJsonPath('data.seo_robots_custom', null)
            ->assertJsonPath('data.seo_noindex_out_of_stock', true)
            ->assertJsonPath('data.seo_sitemap_change_frequency', 'daily')
            ->assertJsonPath('data.inactive_fields', [
                'seo_google_analytics_id',
                'seo_google_tag_manager_id',
                'seo_facebook_pixel_id',
                'seo_sitemap_change_frequency',
            ]);
        $this->putJson($url, ['seo_sitemap_change_frequency' => null])
            ->assertOk()->assertJsonPath('data.seo_sitemap_change_frequency', 'weekly');
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'seo.settings_changed']);
    }

    public function test_public_sitemap_does_not_require_authentication(): void
    {
        // Public routes must NOT return 401 — they resolve tenant from host/header
        // and 404 when unresolved. This proves no auth guard is on the group.
        $response = $this->get('/robots.txt');

        $this->assertNotSame(401, $response->getStatusCode());
    }

    private function createCategory(int $tenantId, string $name): Category
    {
        $category = Category::create(['tenant_id' => $tenantId, 'sort_order' => 0, 'is_active' => 1]);
        CategoryTranslation::create([
            'category_id' => $category->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => 'seo-category-'.$category->id,
        ]);

        return $category;
    }
}
