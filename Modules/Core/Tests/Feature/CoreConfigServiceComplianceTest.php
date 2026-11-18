<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Services\CoreConfigService;
use Tests\TestCase;

/**
 * REQ-022-001 / US1 — Service Layer Compliance for CoreConfig.
 *
 * Constitution Principle II (Module-First Architecture): the three
 * CoreConfig controllers (Admin/Tenant/User) must resolve their dependency
 * via CoreConfigServiceInterface, never CoreConfigRepository directly.
 *
 * These tests prove the binding exists, the service implements the interface,
 * and the admin read/update flow still returns an unchanged response shape
 * through the new Service layer.
 */
class CoreConfigServiceComplianceTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // A role with permission_type=all grants every permission check, so the
        // test isolates the Service-layer concern rather than authorization
        // (which is covered by PresignedUploadAuthorizationTest / US2).
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);

        $this->admin = Admin::create([
            'name' => 'Compliance Admin',
            'username' => 'compliance_admin',
            'email' => 'compliance@example.test',
            'phone' => '1000000001',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    public function test_container_binds_core_config_service_interface_to_implementation(): void
    {
        $resolved = app(CoreConfigServiceInterface::class);

        $this->assertInstanceOf(CoreConfigService::class, $resolved);
    }

    public function test_admin_config_index_returns_data_through_the_service_layer(): void
    {
        // Only keys declared in Modules/Core/config/core_config.php survive
        // the registry merge — a made-up key is dropped from the response.
        CoreConfig::create([
            'key' => 'title_en',
            'value' => 'Compliance Store',
            'type' => CoreConfig::TYPE_STRING,
            'display_name' => 'Title (English)',
            'section' => CoreConfig::SECTION_TYPE_GENERAL,
        ]);

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/configs');

        $response->assertOk();
        $response->assertJsonPath('data.title_en.value', 'Compliance Store');
    }

    public function test_admin_config_update_persists_through_the_service_layer(): void
    {
        // A string config declared in config/core_config.php is needed so the
        // repository's updateConfigs() recognizes the key. Seed one directly.
        config()->set('core_config.compliance_key', [
            'value' => null,
            'type' => 'string',
            'section' => CoreConfig::SECTION_TYPE_GENERAL,
            'display_name' => 'Compliance Key',
        ]);

        $response = $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/configs', [
                'compliance_key' => 'updated-value',
            ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $this->assertDatabaseHas('core_configs', [
            'key' => 'compliance_key',
            'value' => 'updated-value',
        ]);
    }
}
