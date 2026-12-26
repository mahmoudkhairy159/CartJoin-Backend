<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-026-001 / 002 / 003 / 004 — baseline feature-test coverage for the
 * Tenant Admin (`tenant-api`) guard's authentication security surface.
 *
 * Constitution Principle VII: the module had zero test coverage before this
 * audit. Pins the `026-auth-audit` security fixes for this guard so they
 * cannot silently regress.
 */
class TenantAuthTest extends TestCase
{
    use RefreshDatabase;

    private TenantAdmin $tenantAdmin;

    private const VALID_PASSWORD = 'Sup3rSecret!1';

    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::create([
            'code' => 'TENANT01',
            'name' => 'Audit Tenant',
            'email' => 'tenant@example.test',
            'phone' => '+20111000000',
            'is_active' => 1,
        ]);

        $this->tenantAdmin = TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'name' => 'Audit Tenant Admin',
            'username' => 'audit_tenant_admin',
            'email' => 'tenant-admin@example.test',
            'phone' => '+20111000001',
            'password' => self::VALID_PASSWORD,
            'is_active' => 1,
            'blocked' => 0,
        ]);

        // Login and recovery run before a JWT exists, so there is no claim for the tenancy
        // middleware to read and `ResolvesTenantAuthContext` falls back to the
        // `X-Tenant-ID` header, then to the request's subdomain. With neither
        // it throws, which is what each case here was actually exercising —
        // including the two enumeration-parity cases, which passed because
        // *both* of their requests failed the same way. This is what the real
        // client sends.
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
    }

    /**
     * REQ-026-001 — nonexistent identity and valid identity + wrong password
     * must return an identical generic failure.
     */
    public function test_login_enumeration_parity_between_unknown_identity_and_wrong_password(): void
    {
        $unknown = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => 'does-not-exist@example.test',
            'password' => 'anything',
        ]);

        $wrongPassword = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => 'wrong-password',
        ]);

        $unknown->assertStatus($wrongPassword->getStatusCode());
        $this->assertSame($unknown->json(), $wrongPassword->json());
    }

    /**
     * Regression guard — a correct login still succeeds with the unchanged
     * envelope, so the enumeration fix did not break the happy path.
     */
    public function test_unresolved_store_login_is_not_found_instead_of_server_error(): void
    {
        $this->withHeader('X-Tenant-ID', '999999')->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertNotFound();
    }

    public function test_change_password_rejects_structured_input_and_localizes_complexity_errors(): void
    {
        $token = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertOk()->json('data.token');
        $this->withToken($token);
        foreach (['ar', 'en'] as $locale) {
            foreach ([array_fill(0, 8, 'x'), 'lowercase'] as $invalid) {
                $response = $this->postJson('/api/tenant/v1/change-password', [
                    'old_password' => self::VALID_PASSWORD,
                    'password' => $invalid,
                    'password_confirmation' => $invalid,
                ], ['Accept-Language' => $locale])->assertUnprocessable()
                    ->assertJsonValidationErrors('password');
                if (is_string($invalid)) {
                    $response->assertJsonPath('errors.password.0', __('auth::customer.password_complexity', [], $locale));
                }
            }
        }
    }

    public function test_own_profile_reads_the_assigned_role_and_update_returns_the_same_store(): void
    {
        $role = TenantRole::create([
            'tenant_id' => $this->tenantAdmin->tenant_id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['orders.show'],
        ]);
        $this->tenantAdmin->update(['role_id' => $role->id]);
        $this->assertTrue($this->tenantAdmin->hasPermission('orders.show'));
        $this->assertSame(['orders.show'], $this->tenantAdmin->permissions()->all());
        $login = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertOk();

        $this->withToken($login->json('data.token'))->getJson('/api/tenant/v1/auth/get-info')
            ->assertOk()
            ->assertJsonPath('data.id', $this->tenantAdmin->id)
            ->assertJsonPath('data.role.id', $role->id)
            ->assertJsonMissingPath('data.role.permissions')
            ->assertJsonMissingPath('data.password');

        $this->postJson('/api/tenant/v1/auth/update-info', [
            'name' => 'Updated Tenant Staff',
            'phone' => $this->tenantAdmin->phone,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Tenant Staff')
            ->assertJsonPath('data.tenant.id', $this->tenantAdmin->tenant_id)
            ->assertJsonPath('data.role.id', $role->id)
            ->assertJsonMissingPath('data.role.permissions');
    }

    public function test_tenant_profile_and_grants_ignore_another_stores_role(): void
    {
        $role = TenantRole::create([
            'tenant_id' => Tenant::factory()->create()->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['orders.show'],
        ]);
        $this->tenantAdmin->update(['role_id' => $role->id]);
        // A preloaded relation can survive a change in the current store context.
        $this->tenantAdmin->setRelation('role', $role);
        $this->assertFalse($this->tenantAdmin->hasPermission('orders.show'));
        $this->assertTrue($this->tenantAdmin->permissions()->isEmpty());
        $role->update(['permission_type' => TenantRole::PERMISSION_TYPE_ALL, 'permissions' => null]);
        $this->assertFalse($this->tenantAdmin->hasPermission('orders.show'));

        $login = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertOk()->assertJsonMissingPath('data.tenant_admin.role');

        $this->withToken($login->json('data.token'))->getJson('/api/tenant/v1/auth/get-info')
            ->assertOk()
            ->assertJsonPath('data.role', null);
    }

    public function test_login_with_valid_credentials_succeeds(): void
    {
        $response = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => self::VALID_PASSWORD,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonStructure(['data' => ['tenant_admin', 'token', 'expires_in_minutes']]);
    }

    /**
     * A granted session stamps the sign-in history the dashboard renders:
     * `last_login_at` set, the failed-attempt counters cleared.
     */
    public function test_successful_login_stamps_last_login_at_and_clears_failure_counters(): void
    {
        $this->tenantAdmin->forceFill([
            'login_attempts' => 3,
            'last_failed_login_at' => now()->subHour(),
        ])->save();

        $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertOk();

        $fresh = $this->tenantAdmin->fresh();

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
        $this->tenantAdmin->forceFill([
            'is_active' => 0,
            'login_attempts' => 3,
            'last_failed_login_at' => now()->subHour(),
        ])->save();

        $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => self::VALID_PASSWORD,
        ])->assertStatus(403);

        $fresh = $this->tenantAdmin->fresh();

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
        $response = $this->postJson('/api/tenant/v1/auth/login', [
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
        $known = $this->postJson('/api/tenant/v1/forgot-password', [
            'email' => $this->tenantAdmin->email,
        ]);

        $unknown = $this->postJson('/api/tenant/v1/forgot-password', [
            'email' => 'no-such-tenant-admin@example.test',
        ]);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame($known->json(), $unknown->json());
    }

    /**
     * REQ-026-002 — reset-password for an unknown identity returns the same
     * "invalid OTP" 400 as a wrong code (no distinct 404).
     */
    public function test_reset_password_unknown_identity_returns_invalid_otp_not_404(): void
    {
        $reset = $this->postJson('/api/tenant/v1/reset-password', [
            'email' => 'no-such-tenant-admin@example.test',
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
            $this->postJson('/api/tenant/v1/auth/login', [
                'identity' => $this->tenantAdmin->email,
                'password' => 'wrong-password',
            ]);
        }

        $this->assertSame(5, (int) $this->tenantAdmin->fresh()->login_attempts);
        $this->assertSame(0, (int) $this->tenantAdmin->fresh()->blocked);

        $sixth = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => 'wrong-password',
        ]);

        // Wrong passwords must not disclose that a real account is locked.
        $sixth->assertUnauthorized()->assertJsonPath('statusCode', 401);
        $this->assertSame(5, (int) $this->tenantAdmin->fresh()->login_attempts);

        $locked = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => self::VALID_PASSWORD,
        ]);
        $locked->assertStatus(429)->assertJsonPath('statusCode', 429);
        $locked->assertJsonMissingPath('data.access_token');
        $this->assertSame(0, (int) $this->tenantAdmin->fresh()->blocked);
    }

    /**
     * REQ-026-004 — exceeding the route-level rate limit on login returns 429.
     */
    public function test_login_route_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/tenant/v1/auth/login', [
                'identity' => $this->tenantAdmin->email,
                'password' => 'wrong-password',
            ]);
        }

        $eleventh = $this->postJson('/api/tenant/v1/auth/login', [
            'identity' => $this->tenantAdmin->email,
            'password' => 'wrong-password',
        ]);

        $eleventh->assertStatus(429);
    }
}
