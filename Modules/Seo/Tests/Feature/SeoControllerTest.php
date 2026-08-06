<?php

declare(strict_types=1);

namespace Modules\Seo\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * REQ-072 RBAC wiring — verifies the routes exist and are correctly guarded,
 * without depending on authenticated-user factories (which several actor
 * modules don't ship). Cross-tenant scoping is covered at the service layer
 * in RedirectChainCollapseTest; permission-check semantics are covered by the
 * CheckPermission middleware's own suite.
 */
final class SeoControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_seo_routes_are_wired_with_names(): void
    {
        $this->assertTrue(Route::has('tenant-api.seo.redirects.index'));
        $this->assertTrue(Route::has('tenant-api.seo.redirects.store'));
        $this->assertTrue(Route::has('tenant-api.seo.redirects.update'));
        $this->assertTrue(Route::has('tenant-api.seo.redirects.destroy'));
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

    public function test_admin_seo_index_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/seo/redirects')->assertUnauthorized();
    }

    public function test_tenant_settings_store_requires_authentication(): void
    {
        $this->putJson('/api/tenant/v1/seo/settings', [])->assertUnauthorized();
    }

    public function test_public_sitemap_does_not_require_authentication(): void
    {
        // Public routes must NOT return 401 — they resolve tenant from host/header
        // and 404 when unresolved. This proves no auth guard is on the group.
        $response = $this->get('/robots.txt');

        $this->assertNotSame(401, $response->getStatusCode());
    }
}
