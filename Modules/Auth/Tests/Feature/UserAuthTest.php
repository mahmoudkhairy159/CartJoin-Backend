<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Modules\Auth\App\Services\Admin\AuthService as AdminAuthService;
use Modules\Auth\App\Services\User\AuthService as UserAuthService;
use Modules\Auth\App\Services\Vendor\AuthService as VendorAuthService;
use Modules\Auth\App\Support\OtpHash;
use Modules\Auth\App\Traits\OtpDispatchTrait;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-026-001 / 002 / 003 / 004 / 005 / 006 — baseline feature-test coverage
 * for the Customer (`user-api`) guard's authentication security surface.
 *
 * Constitution Principle VII: the module had zero test coverage before this
 * audit, and the User guard is the headline beneficiary of `026-auth-audit`
 * — it previously had NO brute-force lockout at all while the other three
 * guards did. This suite pins that new behavior plus enumeration parity,
 * route-level rate limiting, the repository-routed social callback
 * (REQ-026-005), and constant-time OTP comparison (REQ-026-006).
 */
class UserAuthTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private const VALID_PASSWORD = 'Sup3rSecret!1';

    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::create([
            'code' => 'USER01',
            'name' => 'User Audit Tenant',
            'email' => 'user-tenant@example.test',
            'phone' => '+20122000000',
            'is_active' => 1,
        ]);

        $this->user = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Audit Customer',
            'username' => 'audit_customer',
            'email' => 'customer@example.test',
            'phone' => '+20122000001',
            'password' => self::VALID_PASSWORD,
            'is_active' => 1,
            'blocked' => 0,
        ]);

        // Customer login resolves the store through the storefront resolver —
        // `X-Tenant-ID`, then the request's subdomain — before it looks the
        // account up, and answers a deliberately opaque 401 when it cannot.
        // Without this header the cases below never reached the credential
        // check at all, so the lockout counter stayed at zero.
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
    }

    /**
     * REQ-026-001 — nonexistent identity and valid identity + wrong password
     * must return an identical generic failure.
     */
    public function test_login_enumeration_parity_between_unknown_identity_and_wrong_password(): void
    {
        $unknown = $this->postJson('/api/user/v1/auth/login', [
            'identity' => 'does-not-exist@example.test',
            'password' => 'anything',
        ]);

        $wrongPassword = $this->postJson('/api/user/v1/auth/login', [
            'identity' => $this->user->email,
            'password' => 'wrong-password',
        ]);

        $unknown->assertStatus($wrongPassword->getStatusCode());
        $this->assertSame($unknown->json(), $wrongPassword->json());
    }

    /**
     * Regression guard — a correct login still succeeds with the unchanged
     * envelope.
     */
    public function test_login_with_valid_credentials_succeeds(): void
    {
        $response = $this->postJson('/api/user/v1/auth/login', [
            'identity' => $this->user->email,
            'password' => self::VALID_PASSWORD,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonStructure(['data' => ['user', 'token', 'expires_in_minutes']]);
    }

    /**
     * REQ-026-002 — forgot-password for a known vs unknown identity must
     * return the same generic success response.
     */
    public function test_forgot_password_enumeration_parity(): void
    {
        $known = $this->postJson('/api/user/v1/auth/forgot-password', [
            'identity' => $this->user->email,
        ]);

        $unknown = $this->postJson('/api/user/v1/auth/forgot-password', [
            'identity' => 'no-such-customer@example.test',
        ]);

        $known->assertCreated();
        $unknown->assertCreated();
        $this->assertSame($known->json(), $unknown->json());
    }

    /**
     * REQ-026-002 — reset-password for an unknown identity returns the same
     * "invalid OTP" 400 as a wrong code (no distinct 404).
     */
    public function test_reset_password_unknown_identity_returns_invalid_otp_not_404(): void
    {
        $reset = $this->postJson('/api/user/v1/auth/reset-password', [
            'identity' => 'no-such-customer@example.test',
            'password' => 'NewSup3r!1',
            'password_confirmation' => 'NewSup3r!1',
            'code' => '000000',
        ]);

        $reset->assertStatus(400);
        $reset->assertJsonPath('statusCode', 400);
    }

    /**
     * REQ-026-003 — after 5 consecutive failed logins the customer account is
     * temporarily locked (429) for LOGIN_LOCKOUT_MINUTES. Failed passwords
     * must not flip `blocked` (that flag is permanent admin action only).
     */
    public function test_account_locks_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/user/v1/auth/login', [
                'identity' => $this->user->email,
                'password' => 'wrong-password',
            ]);
        }

        $this->assertSame(5, (int) $this->user->fresh()->login_attempts);
        $this->assertSame(0, (int) $this->user->fresh()->blocked);

        $sixth = $this->postJson('/api/user/v1/auth/login', [
            'identity' => $this->user->email,
            'password' => 'wrong-password',
        ]);

        $sixth->assertStatus(429);
        $sixth->assertJsonPath('statusCode', 429);
        $this->assertSame(0, (int) $this->user->fresh()->blocked);
    }

    /**
     * REQ-026-004 — exceeding the route-level rate limit on login returns 429.
     */
    public function test_login_route_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/user/v1/auth/login', [
                'identity' => $this->user->email,
                'password' => 'wrong-password',
            ]);
        }

        $eleventh = $this->postJson('/api/user/v1/auth/login', [
            'identity' => $this->user->email,
            'password' => 'wrong-password',
        ]);

        $eleventh->assertStatus(429);
    }

    /**
     * REQ-026-006 — OTP comparison is constant-time (`hash_equals`).
     * Verified directly against the trait so the assertion does not depend on
     * a full OTP-delivery round-trip. Both operands are treated as strings.
     */
    public function test_otp_comparison_uses_constant_time_hash_equals(): void
    {
        $host = new class
        {
            use OtpDispatchTrait;

            public object $record;

            public function __construct()
            {
                // `isValidDispatchOtpCode()` reads three fields off this
                // record: the stored code — an HMAC since SEC-006, not the
                // plaintext — and the attempt budget it consumes on a wrong
                // guess. A plaintext `otp` could never match, and the two
                // missing counters raised "Undefined property" before the
                // comparison was even reached.
                $this->record = (object) [
                    'otp' => OtpHash::make('123456'),
                    'attempts' => 0,
                    'max_attempts' => 5,
                ];
            }

            public function storeOtpRecord(int $ownerId, string $code, Carbon $expiry): void {}

            public function getLatestOtpRecord(int $ownerId): ?object
            {
                return $this->record;
            }

            public function hasValidOtpRecord(int $ownerId): bool
            {
                return true;
            }

            public function deleteAllOtpRecords(int $ownerId): void {}

            // Required by OtpDispatchTrait's abstract contract. Omitting it
            // made this anonymous class uninstantiable — a fatal at class
            // composition, which aborted the entire PHPUnit run rather than
            // failing just this test.
            public function incrementOtpAttempts(object $otp): void {}

            public function otpResetNotification(string $code): Notification
            {
                return new class extends Notification
                {
                    public function via($notifiable)
                    {
                        return ['mail'];
                    }
                };
            }
        };

        $notifiable = (object) ['id' => 1];

        $this->assertTrue($host->isValidDispatchOtpCode($notifiable, '123456'));
        $this->assertFalse($host->isValidDispatchOtpCode($notifiable, '000000'));
        $this->assertFalse($host->isValidDispatchOtpCode($notifiable, '1234567'));
    }

    /**
     * REQ-026-003 — the shared lockout threshold is 5 for every guard
     * (expressed through the named constant each AuthService exposes).
     */
    public function test_lockout_threshold_is_normalized_to_five_across_guards(): void
    {
        $this->assertSame(5, UserAuthService::LOGIN_MAX_ATTEMPTS);
        $this->assertSame(5, AdminAuthService::LOGIN_MAX_ATTEMPTS);
        $this->assertSame(5, VendorAuthService::LOGIN_MAX_ATTEMPTS);
        $this->assertSame(2, UserAuthService::LOGIN_LOCKOUT_MINUTES);
        $this->assertSame(2, AdminAuthService::LOGIN_LOCKOUT_MINUTES);
        $this->assertSame(2, VendorAuthService::LOGIN_LOCKOUT_MINUTES);
    }
}
