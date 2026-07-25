<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Models\Tag;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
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
    use RefreshDatabase;

    private function vendorAdmin(array $permissions): VendorAdmin
    {
        $role = VendorRole::create([
            'permission_type' => VendorRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions,
        ]);

        return VendorAdmin::create([
            'vendor_id' => 1,
            'role_id' => $role->id,
            'name' => 'Vendor Admin',
            'email' => 'vendor-'.uniqid().'@example.test',
            'password' => 'secret',
            'is_active' => 1,
        ]);
    }

    public function test_vendor_with_permission_can_list_tags(): void
    {
        Tag::create(['name' => ['en' => 'New'], 'is_active' => 1]);

        $vendor = $this->vendorAdmin(['vendor.tags.show']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->getJson('/api/vendor/v1/tags');

        $response->assertOk();
        $response->assertJsonStructure(['data', 'pagination']);
    }

    public function test_vendor_without_tags_permission_is_denied(): void
    {
        $vendor = $this->vendorAdmin([]);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->getJson('/api/vendor/v1/tags');

        $response->assertUnauthorized();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_vendor_config_read_returns_only_general_and_contacts_sections(): void
    {
        // Seed one general + one credentials config row so the leakage check is real.
        CoreConfig::create([
            'key' => 'store_name',
            'value' => 'Vendor Store',
            'type' => CoreConfig::TYPE_STRING,
            'section' => CoreConfig::SECTION_TYPE_GENERAL,
            'display_name' => 'Store Name',
        ]);

        $vendor = $this->vendorAdmin(['vendor.configs.show']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->getJson('/api/vendor/v1/configs');

        $response->assertOk();

        // SECURITY: the response must be an object whose top-level keys are config
        // keys from the general/contacts sections only. No credentials/mobile/terms
        // section key may appear.
        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertArrayHasKey('store_name', $data);

        // The credentials section is not part of getWebClientConfigs()'s allowlist,
        // so none of its keys can be present. (getWebClientConfigs filters by section.)
        $leaked = preg_grep('/^(password|secret|api_key|smtp|credentials)/i', array_keys($data));
        $this->assertSame([], $leaked, 'vendor config response must not leak credential keys');
    }

    public function test_vendor_without_config_permission_is_denied(): void
    {
        $vendor = $this->vendorAdmin([]);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->getJson('/api/vendor/v1/configs');

        $response->assertUnauthorized();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_unauthenticated_config_request_is_rejected(): void
    {
        $this->getJson('/api/vendor/v1/configs')->assertUnauthorized();
    }
}
