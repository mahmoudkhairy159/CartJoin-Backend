<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\App\Models\Color;
use Modules\Core\App\Models\ColorTranslation;
use Modules\Core\Tests\Concerns\InteractsWithApprovedVendorWorkspace;
use Tests\TestCase;

/**
 * REQ-062-001 / US1 — Vendor reads Colors through the vendor-api surface.
 *
 * Constitution Principle IV: the vendor colors routes carry auth:vendor-api
 * AND vendorPermission:vendor.colors.show. Colors are platform-wide reference
 * data (not tenant-scoped), so a vendor sees the same set every surface sees.
 *
 * NOTE: uses RefreshDatabase. The repo's cross-module migration graph needs
 * `php artisan module:migrate-fresh-ordered` ordering; a clean run requires
 * that ordering in the test bootstrap (a pre-existing repo-wide test-infra
 * gap, not specific to this feature).
 */
class VendorColorReadTest extends TestCase
{
    use InteractsWithApprovedVendorWorkspace;
    use RefreshDatabase;

    public function test_vendor_with_permission_can_list_colors(): void
    {
        $color = Color::create(['code' => '#FF0000']);
        ColorTranslation::create([
            'color_id' => $color->id,
            'locale' => 'en',
            'title' => 'Red',
        ]);

        $vendor = $this->vendorAdmin(['vendor.colors.show']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->getJson('/api/vendor/v1/colors');

        $response->assertOk();
        // The paginated collection sits inside the success envelope's `data`.
        $response->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_vendor_with_permission_can_show_a_color(): void
    {
        $color = Color::create(['code' => '#00FF00']);
        ColorTranslation::create([
            'color_id' => $color->id,
            'locale' => 'en',
            'title' => 'Green',
        ]);

        $vendor = $this->vendorAdmin(['vendor.colors.show']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->getJson('/api/vendor/v1/colors/'.$color->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $color->id);
        $response->assertJsonPath('data.code', '#00FF00');
    }

    public function test_vendor_without_permission_is_denied(): void
    {
        $vendor = $this->vendorAdmin([]); // no vendor.colors.show

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->getJson('/api/vendor/v1/colors');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_authenticated_vendor_without_tenant_workspace_is_not_found(): void
    {
        $vendor = $this->vendorAdmin(['vendor.colors.show']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->getJson('/api/vendor/v1/colors');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->getJson('/api/vendor/v1/colors');

        $response->assertUnauthorized();
    }
}
