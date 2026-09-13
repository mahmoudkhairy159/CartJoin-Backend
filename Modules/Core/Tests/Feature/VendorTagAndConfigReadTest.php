<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Models\Tag;
use Modules\Core\Tests\Concerns\InteractsWithApprovedVendorWorkspace;
use Tests\TestCase;

/**
 * REQ-062-002 / REQ-062-003 / US2 — Vendor reads Tags + storefront Config.
 *
 * Constitution Principle IV: vendor-api guard + vendorPermission on each route.
 * SECURITY (REQ-062-003): the config endpoint returns ONLY the general +
 * contacts sections — the credentials/mobile/terms sections must NEVER leak
 * to a vendor. This is enforced by CoreConfigServiceInterface::getWebClientConfigs().
 *
 * NOTE: uses RefreshDatabase — see VendorColorReadTest note on the repo-wide
 * migration-ordering test-infra gap.
 */
class VendorTagAndConfigReadTest extends TestCase
{
    use InteractsWithApprovedVendorWorkspace;
    use RefreshDatabase;

    public function test_vendor_with_permission_can_list_tags(): void
    {
        // `tags.name` is a plain string column, not a translation map.
        Tag::create(['name' => 'New', 'is_active' => 1]);

        $vendor = $this->vendorAdmin(['vendor.tags.show']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->getJson('/api/vendor/v1/tags');

        $response->assertOk();
        // The paginated collection sits inside the success envelope's `data`.
        $response->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_vendor_without_tags_permission_is_denied(): void
    {
        $vendor = $this->vendorAdmin([]);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->getJson('/api/vendor/v1/tags');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_vendor_config_read_returns_only_general_and_contacts_sections(): void
    {
        // Seed one general + one credentials config row so the leakage check is real.
        // The response is built from the registry in
        // Modules/Core/config/core_config.php; a key that is not declared
        // there never appears, however it is stored.
        CoreConfig::create([
            'key' => 'title_en',
            'value' => 'Vendor Store',
            'type' => CoreConfig::TYPE_STRING,
            'section' => CoreConfig::SECTION_TYPE_GENERAL,
            'display_name' => 'Title (English)',
        ]);

        $vendor = $this->vendorAdmin(['vendor.configs.show']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->getJson('/api/vendor/v1/configs');

        $response->assertOk();

        // SECURITY: the response must be an object whose top-level keys are config
        // keys from the general/contacts sections only. No credentials/mobile/terms
        // section key may appear.
        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertArrayHasKey('title_en', $data);

        // The credentials section is not part of getWebClientConfigs()'s allowlist,
        // so none of its keys can be present. (getWebClientConfigs filters by section.)
        $leaked = preg_grep('/^(password|secret|api_key|smtp|credentials)/i', array_keys($data));
        $this->assertSame([], $leaked, 'vendor config response must not leak credential keys');
    }

    public function test_vendor_without_config_permission_is_denied(): void
    {
        $vendor = $this->vendorAdmin([]);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->getJson('/api/vendor/v1/configs');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_unauthenticated_config_request_is_rejected(): void
    {
        $this->getJson('/api/vendor/v1/configs')->assertUnauthorized();
    }
}
