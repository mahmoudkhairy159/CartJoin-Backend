<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Models\PlatformSetting;
use Tests\TestCase;

/**
 * REQ-032-001 (typed registry), REQ-032-006 (cache invalidation),
 * REQ-032-007 (audit actor), REQ-032-008 (encryption) — Admin surface.
 */
class PlatformSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // permission_type=all grants every `permission:` key, isolating these
        // tests from RBAC (which Admin's own suite covers).
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);

        $this->admin = Admin::create([
            'name' => 'Settings Admin',
            'username' => 'settings_admin',
            'email' => 'settings@example.test',
            'phone' => '3000000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    public function test_index_returns_every_registered_key(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/settings/platform');

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $keys = array_column($response->json('data'), 'key');

        $this->assertContains('default_currency_id', $keys);
        $this->assertContains('default_return_window_days', $keys);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/admin/v1/settings/platform')->assertUnauthorized();
    }

    public function test_unregistered_key_is_rejected_with_422(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/platform', [
                'totally_made_up_key' => 'x',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('statusCode', 422);
        $this->assertArrayHasKey('totally_made_up_key', $response->json('errors'));

        $this->assertDatabaseMissing('platform_settings', ['key' => 'totally_made_up_key']);
    }

    public function test_wrong_typed_value_is_rejected_with_422(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/platform', [
                // registered as an integer with min:0
                'default_return_window_days' => 'not-a-number',
            ]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('default_return_window_days', $response->json('errors'));
    }

    public function test_provider_allowlist_rejects_unsupported_and_internal_providers(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/platform', ['payment_providers_enabled' => 'cod,system_credit,stripe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_providers_enabled');

        $this->putJson('/api/admin/v1/settings/platform', ['payment_providers_enabled' => 'COD, paymob'])
            ->assertOk();
    }

    public function test_empty_payload_is_rejected_with_422(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/platform', [])
            ->assertStatus(422);
    }

    /**
     * REQ-032-006 — a read immediately after a write must reflect the new
     * value; a stale cache entry here would be the failure this pins.
     */
    public function test_valid_write_is_reflected_on_the_next_read(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/settings/platform')
            ->assertOk();

        $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/platform', [
                'default_return_window_days' => 30,
            ])
            ->assertOk();

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/settings/platform');

        $settings = collect($response->json('data'))->keyBy('key');

        $this->assertSame(30, $settings['default_return_window_days']['value']);
        $this->assertSame(
            30,
            app(PlatformSettingServiceInterface::class)->get('default_return_window_days')
        );
    }

    /**
     * REQ-032-007 — the acting admin is recorded on the row via the
     * polymorphic actor columns.
     */
    public function test_write_records_the_acting_admin(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/platform', [
                'default_return_window_days' => 21,
            ])
            ->assertOk();

        $row = PlatformSetting::where('key', 'default_return_window_days')->firstOrFail();

        $this->assertSame($this->admin->id, $row->created_by_id);
        $this->assertSame(Admin::class, $row->created_by_type);
    }

    /**
     * REQ-032-008 — the raw column is ciphertext and no API response ever
     * carries the plaintext, not even on the Admin surface.
     */
    public function test_encrypted_setting_is_not_stored_or_returned_in_plaintext(): void
    {
        $secret = 'sk_live_super_secret_value';

        $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/platform', [
                'payment_provider_shared_secret' => $secret,
            ])
            ->assertOk();

        $raw = DB::table('platform_settings')
            ->where('key', 'payment_provider_shared_secret')
            ->value('value');

        $this->assertNotSame($secret, $raw);
        $this->assertStringNotContainsString($secret, (string) $raw);

        // The model still round-trips the real value for internal consumers.
        $this->assertSame(
            $secret,
            PlatformSetting::where('key', 'payment_provider_shared_secret')->first()->value
        );

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/settings/platform');

        $this->assertStringNotContainsString($secret, $response->getContent());

        $settings = collect($response->json('data'))->keyBy('key');
        $this->assertSame('********', $settings['payment_provider_shared_secret']['value']);
        $this->assertTrue($settings['payment_provider_shared_secret']['is_configured']);
        $this->assertSame('configured', $settings['payment_provider_shared_secret']['secret_status']);
    }

    public function test_unreadable_secret_can_be_replaced_and_is_never_treated_as_plaintext(): void
    {
        $key = 'payment_provider_shared_secret';
        $url = '/api/admin/v1/settings/platform';
        $settings = app(PlatformSettingServiceInterface::class);
        $settings->update([$key => 'original-test-value']);
        DB::table('platform_settings')->where('key', $key)->update(['value' => 'unreadable-test-credential']);

        $this->assertNull($settings->get($key));
        $response = $this->actingAs($this->admin, 'admin-api')->getJson($url)->assertOk();
        $this->assertStringNotContainsString('unreadable-test-credential', $response->getContent());
        $secret = collect($response->json('data'))->keyBy('key')->get($key);
        $this->assertSame('replacement_required', $secret['secret_status']);
        $this->assertFalse($secret['is_configured']);

        $this->putJson($url, [$key => '********'])->assertOk();
        $this->assertSame('unreadable-test-credential', DB::table('platform_settings')->where('key', $key)->value('value'));

        $this->putJson($url, [$key => 'replacement-test-value'])->assertOk();
        $this->assertSame('replacement-test-value', $settings->get($key));
    }

    public function test_versioned_platform_writes_can_be_restored_without_ever_restoring_credentials(): void
    {
        $url = '/api/admin/v1/settings/platform';
        $header = 'X-Settings-Revision';
        $this->actingAs($this->admin, 'admin-api')->getJson($url)->assertOk()->assertHeader($header, '0');

        $this->putJson($url, [
            'default_return_window_days' => 21,
            'payment_provider_shared_secret' => 'fixture-secret-for-history',
        ], [$header => '0'])->assertOk()->assertHeader($header, '1');

        $this->putJson($url, ['default_return_window_days' => 30], [$header => '0'])
            ->assertConflict()->assertJsonPath('errors.code', 'settings_revision_conflict');

        $history = $this->getJson($url.'/history')->assertOk()
            ->assertJsonPath('data.0.changes.default_return_window_days.old', 14)
            ->assertJsonPath('data.0.redacted_keys.0', 'payment_provider_shared_secret');
        $this->assertStringNotContainsString('fixture-secret-for-history', $history->getContent());
        $change = $history->json('data.0.id');

        $this->postJson($url."/history/{$change}/restore")->assertUnprocessable();
        $this->postJson($url."/history/{$change}/restore?default_vendor_marketplace_enabled=0", [], [$header => '1'])
            ->assertOk()->assertHeader($header, '2');

        $service = app(PlatformSettingServiceInterface::class);
        $this->assertEquals(14, $service->get('default_return_window_days'));
        $this->assertTrue($service->get('default_vendor_marketplace_enabled'));
        $this->assertSame('fixture-secret-for-history', $service->get('payment_provider_shared_secret'));
    }
}
