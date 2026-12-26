<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Auth\App\Contracts\Admin\AuthServiceInterface;
use Modules\Auth\App\Contracts\LoginStateRepositoryInterface;
use Tests\TestCase;

/**
 * REQ-026-001 / 002 / 003 / 004 / 006 — baseline feature-test coverage for
 * the Admin (`admin-api`) guard's authentication security surface.
 *
 * Constitution Principle VII (Observability and Testability): the module had
 * zero test coverage before this audit. This suite pins the security fixes
 * shipped in `026-auth-audit` so a future refactor cannot silently regress
 * them: account-enumeration parity on login + forgot-password, the normalized
 * 5-attempt lockout, route-level rate limiting, and the enumeration-safe
 * reset/verify error mapping.
 */
class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private const VALID_PASSWORD = 'Sup3rSecret!1';

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);

        $this->admin = Admin::create([
            'name' => 'Audit Admin',
            'username' => 'audit_admin',
            'email' => 'audit@example.test',
            'phone' => '+2010000001',
            'password' => self::VALID_PASSWORD,
            'role_id' => $role->id,
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    /**
     * REQ-026-001 — nonexistent identity and valid identity + wrong password
     * must return an identical generic failure (same status, shape, message).
     */
    public function test_login_enumeration_parity_between_unknown_identity_and_wrong_password(): void
    {
        $unknown = $this->postJson('/api/admin/v1/auth/login', [
            'identity' => 'does-not-exist@example.test',
            'password' => 'anything',
        ]);

        $wrongPassword = $this->postJson('/api/admin/v1/auth/login', [
            'identity' => $this->admin->email,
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
        $response = $this->postJson('/api/admin/v1/auth/login', [
            'identity' => $this->admin->email,
            'password' => self::VALID_PASSWORD,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonStructure(['data' => ['admin', 'token', 'expires_in_minutes']]);
    }

    /**
     * REQ-026-001 — a nonexistent identity no longer produces a distinct 422
     * validation error from the removed `DB::table()->exists()` pre-check.
     */
    public function test_login_with_unknown_identity_does_not_return_422_validation_error(): void
    {
        $response = $this->postJson('/api/admin/v1/auth/login', [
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
        $known = $this->postJson('/api/admin/v1/forgot-password', [
            'email' => $this->admin->email,
        ]);

        $unknown = $this->postJson('/api/admin/v1/forgot-password', [
            'email' => 'no-such-admin@example.test',
        ]);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame($known->json(), $unknown->json());
    }

    /**
     * REQ-026-002 — reset-password and verify-otp for an unknown identity
     * return the same "invalid OTP" 400 as a wrong code (no distinct 404).
     */
    public function test_reset_password_unknown_identity_returns_invalid_otp_not_404(): void
    {
        $reset = $this->postJson('/api/admin/v1/reset-password', [
            'email' => 'no-such-admin@example.test',
            'password' => 'NewSup3r!1',
            'password_confirmation' => 'NewSup3r!1',
            'code' => '000000',
        ]);

        $reset->assertStatus(400);
        $reset->assertJsonPath('statusCode', 400);

        $verify = $this->postJson('/api/admin/v1/verify-otp-code', [
            'email' => 'no-such-admin@example.test',
            'code' => '000000',
        ]);

        $verify->assertStatus(400);
        $verify->assertJsonPath('statusCode', 400);
    }

    /**
     * REQ-026-003 — after 5 consecutive failed logins the account is
     * temporarily locked (429) for LOGIN_LOCKOUT_MINUTES. Failed passwords
     * must not flip `blocked` (that flag is permanent admin action only).
     */
    public function test_account_locks_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/admin/v1/auth/login', [
                'identity' => $this->admin->email,
                'password' => 'wrong-password',
            ]);
        }

        $this->assertSame(5, (int) $this->admin->fresh()->login_attempts);
        $this->assertSame(0, (int) $this->admin->fresh()->blocked);

        $sixth = $this->postJson('/api/admin/v1/auth/login', [
            'identity' => $this->admin->email,
            'password' => 'wrong-password',
        ]);

        $sixth->assertStatus(429);
        $sixth->assertJsonPath('statusCode', 429);
        $this->assertSame(0, (int) $this->admin->fresh()->blocked);
    }

    /**
     * REQ-026-004 — exceeding the route-level rate limit on login returns 429,
     * independent of the per-account lockout state.
     */
    public function test_login_route_is_rate_limited(): void
    {
        // `throttle:10,1` allows 10 requests/minute; the 11th is rejected with 429.
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/admin/v1/auth/login', [
                'identity' => $this->admin->email,
                'password' => 'wrong-password',
            ]);
        }

        $eleventh = $this->postJson('/api/admin/v1/auth/login', [
            'identity' => $this->admin->email,
            'password' => 'wrong-password',
        ]);

        $eleventh->assertStatus(429);
    }

    /**
     * REQ-026-004 — forgot-password route is independently rate-limited.
     */
    public function test_forgot_password_route_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/admin/v1/forgot-password', [
                'email' => 'rate-limit-probe@example.test',
            ]);
        }

        $sixth = $this->postJson('/api/admin/v1/forgot-password', [
            'email' => 'rate-limit-probe@example.test',
        ]);

        $sixth->assertStatus(429);
    }

    public function test_rejected_login_state_never_leaves_a_signed_in_staff_guard(): void
    {
        $events = Admin::getEventDispatcher();
        Admin::setEventDispatcher(clone $events);
        try {
            Admin::updating(static fn () => false);
            app(AuthServiceInterface::class)->login(['identity' => $this->admin->email, 'password' => self::VALID_PASSWORD]);
            self::fail('A cancelled login state write returned a session.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not saved', $error->getMessage());
        } finally {
            Admin::setEventDispatcher($events);
        }

        self::assertNull($this->admin->fresh()->last_login_at);
        $this->assertGuest('admin-api');
    }

    public function test_login_state_requires_a_persisted_actor_even_when_only_one_row_exists(): void
    {
        $state = app(LoginStateRepositoryInterface::class);
        foreach (['recordFailure', 'recordSuccess', 'clearFailures'] as $method) {
            $unpersisted = $this->admin->replicate();
            try {
                $state->{$method}($unpersisted);
                self::fail('Login activity accepted an account that had not been saved.');
            } catch (\LogicException $error) {
                self::assertStringContainsString('persisted', $error->getMessage());
            }
            self::assertSame(0, (int) $this->admin->fresh()->login_attempts);
            self::assertDatabaseCount('admins', 1);
        }
    }
}
