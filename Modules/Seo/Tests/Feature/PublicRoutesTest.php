<?php

declare(strict_types=1);

namespace Modules\Seo\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
use Modules\Seo\App\Enums\SeoRedirectType;
use Modules\Seo\App\Models\SeoRedirect;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-072-003 (public host-/header-resolved routes) +
 * REQ-072-004 (redirect middleware hit tracking + passthrough).
 */
final class PublicRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_robots_txt_resolves_tenant_by_x_tenant_id_header_and_returns_200(): void
    {
        $tenant = Tenant::factory()->create();

        $response = $this->withHeaders(['X-Tenant-Id' => (string) $tenant->id])
            ->get('/robots.txt');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertStringContainsString('User-agent:', $response->getContent());
    }

    public function test_unresolved_tenant_yields_404_never_a_global_response(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertNotFound();
    }

    public function test_redirect_query_rejects_invalid_recording_flags_only_after_tenant_resolution(): void
    {
        $api = '/api/user/v1/seo/redirects/resolve?path=%2Fold';
        $this->getJson($api.'&record_miss[]=1')->assertNotFound();
        $tenant = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson($api.'&recordMiss[]=1')->assertUnprocessable()
            ->assertJsonValidationErrors('record_miss')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($api.'&record_miss=false')->assertNotFound();
        $this->getJson('/api/user/v1/seo/redirects/resolve?path=https://invalid.test')->assertUnprocessable();
        $this->get('/sitemap-products.xml?v[]=bad')->assertNotFound();
    }

    public function test_sitemap_xml_404s_when_not_yet_generated(): void
    {
        $tenant = Tenant::factory()->create();

        $response = $this->withHeaders(['X-Tenant-Id' => (string) $tenant->id])
            ->get('/sitemap.xml');

        $response->assertNotFound();
    }

    public function test_sitemap_xml_serves_after_generation(): void
    {
        $tenant = Tenant::factory()->create();
        app(SitemapGeneratorServiceInterface::class)
            ->generateSitemap((int) $tenant->id);

        $response = $this->withHeaders(['X-Tenant-Id' => (string) $tenant->id])
            ->get('/sitemap.xml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertStringContainsString('<sitemapindex', $response->getContent());
    }

    public function test_invalid_sitemap_type_404s(): void
    {
        $tenant = Tenant::factory()->create();

        $response = $this->withHeaders(['X-Tenant-Id' => (string) $tenant->id])
            ->get('/sitemap-bogus.xml');

        $response->assertNotFound();
    }

    // ------------------------------------------------------------------
    // REQ-072-004 — redirect middleware
    // ------------------------------------------------------------------

    public function test_matching_path_redirects_with_the_rows_type_and_increments_hit_count(): void
    {
        $tenant = Tenant::factory()->create();
        /** @var SeoRedirect $redirect */
        $redirect = SeoRedirect::create([
            'tenant_id' => $tenant->id,
            'from_path' => '/old-path',
            'to_path' => '/new-path',
            'type' => SeoRedirectType::MOVED_PERMANENTLY->value,
            'is_active' => 1,
            'hit_count' => 0,
        ]);

        $response = $this->withHeaders(['X-Tenant-Id' => (string) $tenant->id])
            ->get('/old-path');

        $response->assertRedirect('/new-path');
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame(1, (int) $redirect->fresh()->hit_count, 'hit_count should increment on traversal.');
    }

    public function test_unmatched_path_passes_through_unaffected(): void
    {
        $tenant = Tenant::factory()->create();
        SeoRedirect::create([
            'tenant_id' => $tenant->id,
            'from_path' => '/old-path',
            'to_path' => '/new-path',
            'type' => SeoRedirectType::MOVED_PERMANENTLY->value,
            'is_active' => 1,
            'hit_count' => 0,
        ]);

        // An unmatched path is unaffected — Laravel returns 404 for the
        // nonexistent route, but crucially NOT a redirect.
        $response = $this->withHeaders(['X-Tenant-Id' => (string) $tenant->id])
            ->get('/some-other-path');

        $this->assertNotSame(301, $response->getStatusCode());
        $this->assertNotSame(302, $response->getStatusCode());
    }

    public function test_inactive_redirect_is_not_honored(): void
    {
        $tenant = Tenant::factory()->create();
        SeoRedirect::create([
            'tenant_id' => $tenant->id,
            'from_path' => '/inactive',
            'to_path' => '/destination',
            'type' => SeoRedirectType::MOVED_PERMANENTLY->value,
            'is_active' => 0, // inactive
            'hit_count' => 0,
        ]);

        $response = $this->withHeaders(['X-Tenant-Id' => (string) $tenant->id])
            ->get('/inactive');

        // No redirect issued for an inactive row.
        $this->assertNotSame(301, $response->getStatusCode());
        $this->assertNotSame(302, $response->getStatusCode());
    }
}
