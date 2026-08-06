<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Enums\ContentBlockType;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\CmsPageTranslation;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\ContentBlockTranslation;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Models\NavigationMenuItem;
use Modules\Cms\App\Models\NavigationMenuTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * Shared fixtures for the Cms feature suite: two tenants, a platform admin,
 * a tenant admin per tenant, and factory helpers for each entity.
 */
abstract class CmsTestCase extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;

    protected Tenant $tenantB;

    protected Admin $platformAdmin;

    protected TenantAdmin $tenantAdminA;

    protected TenantAdmin $tenantAdminB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = $this->createTenant('CMS_A', 'cms-a@example.test', '+9700000001');
        $this->tenantB = $this->createTenant('CMS_B', 'cms-b@example.test', '+9700000002');

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'cms_platform_admin',
            'email' => 'cms.platform@example.test',
            'phone' => '9700000003',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->tenantAdminA = $this->createTenantAdmin($this->tenantA, 'a');
        $this->tenantAdminB = $this->createTenantAdmin($this->tenantB, 'b');
    }

    protected function createTenant(string $code, string $email, string $phone): Tenant
    {
        return Tenant::create([
            'code' => $code,
            'email' => $email,
            'phone' => $phone,
            'is_active' => 1,
        ]);
    }

    protected function createTenantAdmin(Tenant $tenant, string $suffix): TenantAdmin
    {
        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $tenant->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant Admin '.strtoupper($suffix),
            'username' => 'cms_tenant_'.$suffix,
            'email' => "cms.tenant.{$suffix}@example.test",
            'phone' => '+97000001'.$suffix,
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    /**
     * A tenant admin whose custom role grants no permission keys at all —
     * used to prove the permission middleware, not just the auth guard.
     */
    protected function deniedTenantAdmin(Tenant $tenant): TenantAdmin
    {
        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $tenant->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
                'permissions' => [],
            ])->id,
            'name' => 'Denied Tenant Admin',
            'username' => 'cms_tenant_denied',
            'email' => 'cms.tenant.denied@example.test',
            'phone' => '+9700000099',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    // ------------------------------------------------------------------
    // Entity factories
    // ------------------------------------------------------------------

    protected function createPage(
        int $tenantId,
        string $slug = 'shipping-policy',
        CmsPageStatus $status = CmsPageStatus::DRAFT,
        array $translations = [],
    ): CmsPage {
        $page = CmsPage::create([
            'tenant_id' => $tenantId,
            'slug' => $slug,
            'status' => $status->value,
            'sort_order' => 0,
        ]);

        $translations = $translations ?: [
            'en' => ['title' => 'Shipping Policy', 'slug' => $slug, 'content' => 'How we ship.'],
        ];

        foreach ($translations as $locale => $values) {
            CmsPageTranslation::create(array_merge([
                'cms_page_id' => $page->id,
                'locale' => $locale,
            ], $values));
        }

        return $page->fresh();
    }

    protected function createContentBlock(
        int $tenantId,
        string $key = 'footer_text',
        array $translations = [],
        int $isActive = 1,
    ): ContentBlock {
        $block = ContentBlock::create([
            'tenant_id' => $tenantId,
            'key' => $key,
            'type' => ContentBlockType::HTML->value,
            'is_active' => $isActive,
        ]);

        $translations = $translations ?: ['en' => ['content' => 'Footer text.']];

        foreach ($translations as $locale => $values) {
            ContentBlockTranslation::create(array_merge([
                'content_block_id' => $block->id,
                'locale' => $locale,
            ], $values));
        }

        return $block->fresh();
    }

    protected function createMenu(
        int $tenantId,
        string $location = 'footer',
        array $items = [],
        int $isActive = 1,
    ): NavigationMenu {
        $menu = NavigationMenu::create([
            'tenant_id' => $tenantId,
            'location' => $location,
            'is_active' => $isActive,
        ]);

        NavigationMenuTranslation::create([
            'navigation_menu_id' => $menu->id,
            'locale' => 'en',
            'name' => ucfirst($location).' Menu',
            'slug' => $location.'-menu',
        ]);

        foreach ($items as $item) {
            NavigationMenuItem::create(array_merge([
                'navigation_menu_id' => $menu->id,
                'is_active' => 1,
                'target' => '_self',
            ], $item));
        }

        return $menu->fresh();
    }

    /**
     * Storefront requests carry no token, so the tenant is selected with the
     * validated X-Tenant-Id header (see StorefrontTenantResolver).
     */
    protected function guest(int $tenantId): static
    {
        return $this->withHeader('X-Tenant-Id', (string) $tenantId);
    }
}
