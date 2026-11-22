<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Models\CoreConfig;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

class CustomerAuthCapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    private const PLATFORM = '/api/platform/v1/customer';

    public function test_capabilities_share_effective_login_and_delivery_rules_on_both_surfaces(): void
    {
        config([
            'user_auth.user.phone_login_enabled' => true,
            'user_auth.user.dual_login_enabled' => false,
            'user_auth.user.sms_otp_enabled' => true,
            'notification.test_sms_enabled' => true,
            'auth.test_customer_email_enabled' => true,
        ]);
        $tenant = Tenant::factory()->create();

        $data = [
            'login_mode' => 'phone',
            'recovery_channels' => ['email', 'sms'],
            'phone_registration_available' => true,
            'recovery_resend_after_seconds' => 60,
        ];
        $this->getJson(self::PLATFORM.'/auth-capabilities')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data', $data);
        $this->getJson('/api/user/v1/customer/auth-capabilities', ['X-Tenant-ID' => $tenant->id])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data', $data);

        $this->postJson(self::PLATFORM.'/login', ['identity' => 'hello@example.test', 'password' => 'Customer@123'])
            ->assertUnprocessable()->assertJsonValidationErrors(['identity']);

        app(CoreConfigServiceInterface::class)->updateConfigs([
            'auth_user_sms_otp_enabled' => false,
            'auth_user_phone_login_enabled' => false,
            'auth_user_otp_resend_cooldown_seconds' => 120,
        ]);

        $this->getJson(self::PLATFORM.'/auth-capabilities')->assertOk()->assertJsonPath('data', [
            'login_mode' => 'email_or_username',
            'recovery_channels' => ['email'],
            'phone_registration_available' => false,
            'recovery_resend_after_seconds' => 60,
        ]);
        $this->postJson(self::PLATFORM.'/login', ['identity' => '+201000000001', 'password' => 'Customer@123'])
            ->assertUnprocessable()->assertJsonValidationErrors(['identity']);
    }

    public function test_invalid_legacy_values_use_environment_and_registry_defaults_on_public_and_runtime_reads(): void
    {
        config(['user_auth.user.dual_login_enabled' => false, 'user_auth.user.otp_ttl_minutes' => 99]);
        CoreConfig::query()->create([
            'key' => 'auth_user_dual_login_enabled', 'value' => 'unrecognised', 'type' => CoreConfig::TYPE_BOOLEAN,
            'display_name' => 'Old invalid value', 'section' => CoreConfig::SECTION_TYPE_GENERAL,
        ]);

        $core = app(CoreConfigServiceInterface::class);
        $this->assertFalse($core->getValue('auth_user_dual_login_enabled'));
        $this->assertSame(5, $core->getValue('auth_user_otp_ttl_minutes'));
        $public = $core->getWebClientConfigs();
        $this->assertSame(0, $public['auth_user_dual_login_enabled']['value']);
        $this->assertSame(5.0, $public['auth_user_otp_ttl_minutes']['value']);
        $this->assertArrayNotHasKey('fallback_config', $public['auth_user_dual_login_enabled']);
        $this->assertArrayNotHasKey('source', $public['auth_user_dual_login_enabled']);

        $admin = $core->getConfigs();
        $this->assertSame('environment', $admin['auth_user_dual_login_enabled']['source']);
        $this->assertSame('default', $admin['auth_user_otp_ttl_minutes']['source']);

        $core->updateConfigs(['auth_user_dual_login_enabled' => true]);
        $this->assertSame('platform', $core->getConfigs()['auth_user_dual_login_enabled']['source']);
    }
}
