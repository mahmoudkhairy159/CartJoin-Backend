<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Services\CoreConfigService;
use Modules\Core\Database\Seeders\CoreConfigSeeder;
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

    public function test_rerunning_the_core_seeder_preserves_operator_values_and_unregistered_rows(): void
    {
        $this->seed(CoreConfigSeeder::class);

        $this->actingAs($this->admin, 'admin-api')->putJson('/api/admin/v1/configs', [
            'title_en' => 'Operator storefront title',
            'auth_user_sms_otp_enabled' => '0',
        ])->assertOk();

        CoreConfig::query()->where('key', 'title_en')->update(['display_name' => 'Old label']);
        CoreConfig::query()->where('key', 'slogan_ar')->delete();
        CoreConfig::query()->create([
            'key' => 'retired_config',
            'value' => 'Previous configuration',
            'type' => CoreConfig::TYPE_STRING,
            'display_name' => 'Retired config',
            'section' => CoreConfig::SECTION_TYPE_GENERAL,
        ]);

        $this->seed(CoreConfigSeeder::class);

        $this->assertDatabaseHas('core_configs', ['key' => 'title_en', 'value' => 'Operator storefront title', 'display_name' => 'Title (English)']);
        $this->assertDatabaseHas('core_configs', ['key' => 'auth_user_sms_otp_enabled', 'value' => '0']);
        $this->assertDatabaseHas('core_configs', ['key' => 'slogan_ar']);
        $this->assertDatabaseHas('core_configs', ['key' => 'retired_config', 'value' => 'Previous configuration']);
    }

    public function test_legacy_notification_retention_over_the_limit_does_not_fall_back_to_earlier_pruning(): void
    {
        CoreConfig::query()->create([
            'key' => 'auto_delete_notifications_days', 'value' => '4000', 'type' => CoreConfig::TYPE_NUMBER,
            'display_name' => 'Notification retention', 'section' => CoreConfig::SECTION_TYPE_GENERAL,
        ]);

        $core = app(CoreConfigServiceInterface::class);
        $this->assertSame(3650, $core->getValue('auto_delete_notifications_days'));
        $this->assertArrayNotHasKey('stored_upper_bound', $core->getConfigs()['auto_delete_notifications_days']);
    }
}
