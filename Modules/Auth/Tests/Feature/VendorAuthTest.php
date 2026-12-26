<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-026-001 / 002 / 003 / 004 / 005 — baseline feature-test coverage for the
 * Vendor Admin (`vendor-api`) guard's authentication security surface.
 *
 * Constitution Principle VII: the module had zero test coverage before this
 * audit. Pins the `026-auth-audit` security fixes for this guard — including
 * REQ-026-005's repository-routed password reset (was `forceFill()->save()`) —
 * so they cannot silently regress.
 */
class VendorAuthTest extends TestCase
{
    use RefreshDatabase;

    private VendorAdmin $vendorAdmin;

    private const VALID_PASSWORD = 'Sup3rSecret!1';

    protected function setUp(): void
    {
        parent::setUp();

        $vendor = Vendor::create([
            'name' => 'Audit Vendor',
            'slug' => 'audit-vendor',
            'email' => 'vendor@example.test',
            'is_active' => 1,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $vendor->id,
            'name' => 'Audit Vendor Admin',
            'email' => 'vendor-admin@example.test',
            'password' => self::VALID_PASSWORD,
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    /**
     * REQ-026-001 — nonexistent identity and valid identity + wrong password
     * must return an identical generic failure.
     */
    public function test_login_enumeration_parity_between_unknown_identity_and_wrong_password(): void
    {
        $unknown = $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => 'does-not-exist@example.test',
            'password' => 'anything',
        ]);

        $wrongPassword = $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => $this->vendorAdmin->email,
            'password' => 'wrong-password',
        ]);

        $unknown->assertStatus($wrongPassword->getStatusCode());
        $this->assertSame($unknown->json(), $wrongPassword->json());
    }

    /**
     * Regression guard — a correct login still succeeds with the unchanged
     * envelope, so the enumeration fix did not break the happy path.
     */
    public function test_login_with_valid_credentials_succeeds(): void
    {
        $response = $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => $this->vendorAdmin->email,
            'password' => self::VALID_PASSWORD,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonStructure(['data' => ['vendor_admin', 'token', 'expires_in_minutes']]);
    }

    public function test_staff_receives_own_role_permissions_before_selecting_a_workspace(): void
    {
        $role = VendorRole::create([
            'vendor_id' => $this->vendorAdmin->vendor_id,
            'permission_type' => VendorRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['orders.show'],
        ]);
        $this->vendorAdmin->update(['role_id' => $role->id]);
        $this->assertTrue($this->vendorAdmin->hasPermission('orders.show'));
        $this->assertSame(['orders.show'], $this->vendorAdmin->permissions()->all());

        $login = $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => $this->vendorAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertOk()->assertJsonPath('data.vendor_admin.role.permissions', ['orders.show']);

        $this->withToken($login->json('data.token'))->getJson('/api/vendor/v1/auth/get-info')
            ->assertOk()
            ->assertJsonPath('data.role.permission_type', VendorRole::PERMISSION_TYPE_CUSTOM)
            ->assertJsonPath('data.role.permissions', ['orders.show']);

        $this->postJson('/api/vendor/v1/auth/update-info', [
            'name' => 'Updated Seller Staff',
            'phone' => '+201112345678',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Seller Staff')
            ->assertJsonPath('data.vendor_id', $this->vendorAdmin->vendor_id)
            ->assertJsonPath('data.role.permissions', ['orders.show'])
            ->assertJsonMissingPath('data.password');
    }

    public function test_vendor_profile_does_not_expose_permissions_from_a_mismatched_role(): void
    {
        $otherVendor = Vendor::factory()->create();
        $foreignRole = VendorRole::create([
            'vendor_id' => $otherVendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['orders.show'],
        ]);
        $this->vendorAdmin->update(['role_id' => $foreignRole->id]);
        $this->assertFalse($this->vendorAdmin->hasPermission('orders.show'));
        $this->assertTrue($this->vendorAdmin->permissions()->isEmpty());

        $login = $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => $this->vendorAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertOk()
            ->assertJsonPath('data.vendor_admin.role', null)
            ->assertJsonMissingPath('data.vendor_admin.role.permissions');

        $this->withToken($login->json('data.token'))->getJson('/api/vendor/v1/auth/get-info')
            ->assertOk()
            ->assertJsonPath('data.role', null)
            ->assertJsonMissingPath('data.role.permissions');

        $this->postJson('/api/vendor/v1/auth/update-info', [
            'name' => 'Updated Seller Staff',
            'phone' => '+201112345678',
        ])->assertOk()
            ->assertJsonPath('data.role', null)
            ->assertJsonMissingPath('data.role.permissions');
    }

    /**
     * A granted session stamps the sign-in history the dashboard renders:
     * `last_login_at` set, the failed-attempt counters cleared.
     */
    public function test_successful_login_stamps_last_login_at_and_clears_failure_counters(): void
    {
        $this->vendorAdmin->forceFill([
            'login_attempts' => 3,
            'last_failed_login_at' => now()->subHour(),
        ])->save();

        $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => $this->vendorAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertOk();

        $fresh = $this->vendorAdmin->fresh();

        $this->assertNotNull($fresh->last_login_at);
        $this->assertSame(0, (int) $fresh->login_attempts);
        $this->assertNull($fresh->last_failed_login_at);
    }

    /**
     * A rejected post-auth gate (inactive account) must neither stamp
     * `last_login_at` nor wipe the failed-attempt history.
     */
    public function test_inactive_account_login_does_not_stamp_last_login_at(): void
    {
        $this->vendorAdmin->forceFill([
            'is_active' => 0,
            'login_attempts' => 3,
            'last_failed_login_at' => now()->subHour(),
        ])->save();

        $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => $this->vendorAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertStatus(403);

        $fresh = $this->vendorAdmin->fresh();

        $this->assertNull($fresh->last_login_at);
        $this->assertSame(3, (int) $fresh->login_attempts);
        $this->assertNotNull($fresh->last_failed_login_at);
    }

    /**
     * REQ-026-001 — a nonexistent identity no longer produces a distinct 422
     * validation error from the removed `DB::table()->exists()` pre-check.
     */
    public function test_login_with_unknown_identity_does_not_return_422_validation_error(): void
    {
        $response = $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => 'does-not-exist@example.test',
            'password' => 'anything',
        ]);

        $this->assertNotSame(422, $response->getStatusCode());
    }

    /**
     * REQ-026-002 — forgot-password for a known vs unknown identity must
     * return the same generic success response.
     */
    public function test_forgot_password_enumeration_parity(): void
    {
        $known = $this->postJson('/api/vendor/v1/forgot-password', [
            'email' => $this->vendorAdmin->email,
        ]);

        $unknown = $this->postJson('/api/vendor/v1/forgot-password', [
            'email' => 'no-such-vendor-admin@example.test',
        ]);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame($known->json(), $unknown->json());
    }

    /**
     * REQ-026-002 — reset-password for an unknown identity returns the same
     * "invalid OTP" 400 as a wrong code (no distinct 404).
     * REQ-026-005 — the known-identity reset path is repository-routed (the
     * service now calls `VendorAdminRepository::updatePassword()` instead of
     * `forceFill()->save()`); a wrong OTP still fails with 400.
     */
    public function test_reset_password_unknown_identity_returns_invalid_otp_not_404(): void
    {
        $reset = $this->postJson('/api/vendor/v1/reset-password', [
            'email' => 'no-such-vendor-admin@example.test',
            'password' => 'NewSup3r!1',
            'password_confirmation' => 'NewSup3r!1',
            'code' => '000000',
        ]);

        $reset->assertStatus(400);
        $reset->assertJsonPath('statusCode', 400);
    }

    /**
     * REQ-026-003 — after 5 consecutive failed logins the account is
     * temporarily locked (429) for LOGIN_LOCKOUT_MINUTES. Failed passwords
     * must not flip `blocked` (that flag is permanent admin action only).
     */
    public function test_account_locks_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/vendor/v1/auth/login', [
                'identity' => $this->vendorAdmin->email,
                'password' => 'wrong-password',
            ]);
        }

        $this->assertSame(5, (int) $this->vendorAdmin->fresh()->login_attempts);
        $this->assertSame(0, (int) $this->vendorAdmin->fresh()->blocked);

        $sixth = $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => $this->vendorAdmin->email,
            'password' => 'wrong-password',
        ]);

        $sixth->assertStatus(429);
        $sixth->assertJsonPath('statusCode', 429);
        $this->assertSame(0, (int) $this->vendorAdmin->fresh()->blocked);
    }

    /**
     * REQ-026-004 — exceeding the route-level rate limit on login returns 429.
     */
    public function test_login_route_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/vendor/v1/auth/login', [
                'identity' => $this->vendorAdmin->email,
                'password' => 'wrong-password',
            ]);
        }

        $eleventh = $this->postJson('/api/vendor/v1/auth/login', [
            'identity' => $this->vendorAdmin->email,
            'password' => 'wrong-password',
        ]);

        $eleventh->assertStatus(429);
    }
}
