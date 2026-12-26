<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Auth\App\Contracts\User\CustomerRegistrationServiceInterface;
use Modules\Auth\App\Contracts\User\CustomerVerificationDeliveryInterface;
use Modules\Auth\App\Jobs\DeliverCustomerVerificationChallenge;
use Modules\Auth\App\Models\CustomerVerificationChallenge;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Contracts\CentralCustomerRegistrationInterface;
use Modules\User\App\Models\CustomerSession;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class GlobalCustomerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/platform/v1/customer';

    private const PHONE = '201099880081';

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true, 'notification.test_sms_enabled' => true]);
        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_challenge_is_private_queued_and_creates_no_customer_before_proof(): void
    {
        $this->postJson(self::BASE.'/registration/challenges', ['phone' => self::PHONE])
            ->assertStatus(202)->assertJsonPath('data.expires_in_seconds', 300)->assertJsonMissingPath('data.code');
        self::assertDatabaseCount('users', 0);
        self::assertDatabaseCount('tenant_customers', 0);
        $record = DB::table('customer_verification_challenges')->first();
        self::assertStringNotContainsString(self::PHONE, $record->destination);
        Queue::assertPushed(DeliverCustomerVerificationChallenge::class, function ($job): bool {
            self::assertSame(1, $job->challengeId);
            self::assertStringNotContainsString(self::PHONE, serialize($job));

            return true;
        });
        Http::assertNothingSent();
    }

    public function test_verified_signup_returns_global_session_without_origin_or_store_membership(): void
    {
        [$id, $code] = $this->challenge();
        $response = $this->postJson(self::BASE.'/register', $this->registration($id, $code))->assertCreated();
        $user = User::sole();
        self::assertNull($user->tenant_id);
        self::assertSame(self::PHONE, $user->normalized_phone);
        self::assertNotNull($user->phone_verified_at);
        self::assertTrue(Hash::check('Customer@123', $user->password));
        self::assertDatabaseCount('tenant_customers', 0);
        Auth::forgetGuards();
        $this->withToken($response->json('data.token'))->getJson(self::BASE.'/session')->assertOk()->assertJsonPath('data.name', 'Global Customer');
        $response->assertJsonMissingPath('data.user')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_global_signup_can_visit_two_stores_without_changing_null_origin_and_local_block_remains_local(): void
    {
        [$id, $code] = $this->challenge();
        $token = $this->postJson(self::BASE.'/register', $this->registration($id, $code))->assertCreated()->json('data.token');
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();
        foreach ([$first, $second] as $tenant) {
            Auth::forgetGuards();
            $this->getJson('/api/user/v1/me/get', ['Authorization' => 'Bearer '.$token, 'X-Tenant-ID' => $tenant->id])->assertOk();
        }
        $user = User::sole();
        self::assertNull($user->tenant_id);
        self::assertSame(2, $user->tenantCustomers()->count());
        DB::table('tenant_customers')->where('tenant_id', $first->id)->update(['blocked' => 1]);
        Auth::forgetGuards();
        $this->getJson('/api/user/v1/me/get', ['Authorization' => 'Bearer '.$token, 'X-Tenant-ID' => $first->id])->assertNotFound();
        Auth::forgetGuards();
        $this->getJson('/api/user/v1/me/get', ['Authorization' => 'Bearer '.$token, 'X-Tenant-ID' => $second->id])->assertOk();
    }

    public function test_five_wrong_guesses_are_persisted_and_correct_code_cannot_bypass_exhaustion(): void
    {
        [$id, $code] = $this->challenge();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::BASE.'/register', $this->registration($id, $code === '100000' ? '100001' : '100000'))->assertUnprocessable();
        }
        self::assertSame(5, CustomerVerificationChallenge::sole()->attempts);
        $this->postJson(self::BASE.'/register', $this->registration($id, $code))->assertUnprocessable();
        self::assertDatabaseCount('users', 0);
    }

    public function test_consumed_and_expired_proofs_cannot_create_accounts(): void
    {
        [$id, $code] = $this->challenge();
        $this->postJson(self::BASE.'/register', $this->registration($id, $code))->assertCreated();
        Auth::forgetGuards();
        $this->postJson(self::BASE.'/register', $this->registration($id, $code))->assertUnprocessable();
        self::assertDatabaseCount('users', 1);
        [$otherId, $otherCode] = $this->challenge('201099880082');
        $this->travel(301)->seconds();
        $this->postJson(self::BASE.'/register', $this->registration($otherId, $otherCode))->assertUnprocessable();
        self::assertDatabaseCount('users', 1);
    }

    public function test_resend_enforces_cooldown_and_invalidates_old_challenge(): void
    {
        [$id, $code] = $this->challenge();
        $this->postJson(self::BASE.'/registration/challenges', ['phone' => self::PHONE])->assertStatus(429)->assertHeader('Retry-After');
        $this->travel(61)->seconds();
        [$newId, $newCode] = $this->challenge();
        self::assertNotSame($id, $newId);
        $this->postJson(self::BASE.'/register', $this->registration($id, $code))->assertUnprocessable();
        $this->postJson(self::BASE.'/register', $this->registration($newId, $newCode))->assertCreated();
    }

    public function test_existing_identity_is_not_overwritten_and_failed_creation_preserves_proof(): void
    {
        $existing = User::factory()->create(['tenant_id' => null, 'phone' => self::PHONE, 'password' => 'Original@123']);
        [$id, $code] = $this->challenge();
        $this->postJson(self::BASE.'/register', $this->registration($id, $code))->assertUnprocessable()->assertJsonValidationErrors('phone');
        self::assertTrue(Hash::check('Original@123', $existing->fresh()->password));
        self::assertNull(CustomerVerificationChallenge::sole()->consumed_at);
        self::assertDatabaseCount('users', 1);
        self::assertDatabaseCount('tenant_customers', 0);
    }

    public function test_signup_rejects_body_tenant_and_production_test_delivery(): void
    {
        $this->postJson(self::BASE.'/registration/challenges', ['phone' => self::PHONE, 'tenant_id' => 1])->assertUnprocessable();
        $this->app->instance('env', 'production');
        $this->postJson(self::BASE.'/registration/challenges', ['phone' => self::PHONE])->assertStatus(503);
        self::assertDatabaseCount('users', 0);
        Http::assertNothingSent();
    }

    public function test_failed_customer_write_rolls_back_created_identity_and_retains_proof_for_retry(): void
    {
        [$id, $code] = $this->challenge();
        $real = app(CentralCustomerRegistrationInterface::class);
        $mock = \Mockery::mock(CentralCustomerRegistrationInterface::class);
        $mock->shouldReceive('createVerifiedPhoneCustomer')->once()->andReturnUsing(function (...$args) use ($real): never {
            $real->createVerifiedPhoneCustomer(...$args);
            throw new \RuntimeException('Synthetic registration commit failure');
        });
        $this->app->instance(CentralCustomerRegistrationInterface::class, $mock);
        $this->postJson(self::BASE.'/register', $this->registration($id, $code))->assertStatus(500);
        self::assertDatabaseCount('users', 0);
        self::assertDatabaseCount('tenant_customers', 0);
        self::assertNull(CustomerVerificationChallenge::sole()->consumed_at);
        $this->app->instance(CentralCustomerRegistrationInterface::class, $real);
        $session = app(CustomerRegistrationServiceInterface::class)->register($this->registration($id, $code));
        self::assertNotEmpty($session['token']);
        self::assertDatabaseCount('users', 1);
    }

    public function test_delivery_job_is_idempotent_and_failed_delivery_never_leaves_a_usable_code(): void
    {
        [$id, $code] = $this->challenge();
        $challenge = CustomerVerificationChallenge::sole();
        $hash = $challenge->code_hash;
        (new DeliverCustomerVerificationChallenge($challenge->id))->handle(app(CustomerRegistrationServiceInterface::class));
        self::assertSame($hash, $challenge->fresh()->code_hash);
        $this->travel(61)->seconds();
        $response = $this->postJson(self::BASE.'/registration/challenges', ['phone' => self::PHONE])->assertStatus(202);
        $mock = \Mockery::mock(CustomerVerificationDeliveryInterface::class);
        $mock->shouldReceive('send')->once()->andReturn(false);
        $this->app->instance(CustomerVerificationDeliveryInterface::class, $mock);
        app(CustomerRegistrationServiceInterface::class)->deliver($challenge->id);
        self::assertNull($challenge->fresh()->code_hash);
        self::assertNull($challenge->fresh()->delivered_at);
        $this->postJson(self::BASE.'/register', $this->registration($response->json('data.challenge_id'), $code))->assertUnprocessable();
        self::assertDatabaseCount('users', 0);
    }

    public function test_destination_and_ip_abuse_limits_cannot_be_bypassed_by_opaque_challenge_rotation(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::BASE.'/registration/challenges', ['phone' => self::PHONE])->assertStatus(202);
            $this->travel(61)->seconds();
        }
        $this->postJson(self::BASE.'/registration/challenges', ['phone' => self::PHONE])->assertStatus(429);
        self::assertDatabaseCount('customer_verification_challenges', 1);
        self::assertDatabaseCount('users', 0);
    }

    public function test_arabic_errors_and_strong_password_validation_are_readable(): void
    {
        [$id, $code] = $this->challenge();
        $this->postJson(self::BASE.'/register', [...$this->registration($id, $code), 'password' => 'weakpass', 'password_confirmation' => 'weakpass'], ['Accept-Language' => 'ar'])
            ->assertUnprocessable()->assertJsonPath('errors.password.0', 'استخدم حرفًا إنجليزيًا كبيرًا وحرفًا صغيرًا ورقمًا ورمزًا.');
        $this->postJson(self::BASE.'/register', $this->registration($id, $code === '100000' ? '100001' : '100000'), ['Accept-Language' => 'ar'])
            ->assertUnprocessable()->assertJsonPath('errors.code.0', 'رمز التحقق غير صحيح أو انتهت صلاحيته.');
        self::assertDatabaseCount('users', 0);
    }

    public function test_pruning_removes_only_long_expired_proofs(): void
    {
        $this->challenge();
        $this->travel(25)->hours();
        $this->challenge('201099880082');
        $this->artisan('auth:prune-customer-challenges')->assertSuccessful();
        self::assertDatabaseCount('customer_verification_challenges', 1);
    }

    public function test_arabic_delivery_survives_queue_boundary_restores_worker_locale_and_sets_customer_preference(): void
    {
        $response = $this->postJson(self::BASE.'/registration/challenges', ['phone' => self::PHONE], ['Accept-Language' => 'ar'])->assertStatus(202);
        $challenge = CustomerVerificationChallenge::sole();
        self::assertSame(2, (int) $challenge->getRawOriginal('locale'));
        app()->setLocale('en');
        (new DeliverCustomerVerificationChallenge($challenge->id))->handle(app(CustomerRegistrationServiceInterface::class));
        self::assertSame('en', app()->getLocale());
        $message = app(SmsTransportInterface::class)->readTestMessage(self::PHONE)['message'];
        self::assertStringContainsString('للاختبار فقط', $message);
        self::assertStringContainsString('رمز التحقق', $message);
        preg_match('/\b(\d{6})\b/', $message, $matches);
        $this->postJson(self::BASE.'/register', $this->registration($response->json('data.challenge_id'), $matches[1]), ['Accept-Language' => 'en'])->assertCreated();
        self::assertSame('ar', User::sole()->preferable_language);
    }

    private function challenge(string $phone = self::PHONE): array
    {
        $response = $this->postJson(self::BASE.'/registration/challenges', ['phone' => $phone])->assertStatus(202);
        app(CustomerRegistrationServiceInterface::class)->deliver((int) CustomerVerificationChallenge::where('public_id', $response->json('data.challenge_id'))->value('id'));
        $message = app(SmsTransportInterface::class)->readTestMessage($phone);
        preg_match('/\b(\d{6})\b/', $message['message'], $matches);

        return [$response->json('data.challenge_id'), $matches[1]];
    }

    private function registration(string $id, string $code): array
    {
        return ['challenge_id' => $id, 'code' => $code, 'name' => 'Global Customer', 'password' => 'Customer@123', 'password_confirmation' => 'Customer@123'];
    }

    public static function rejectedWrites(): array
    {
        return [
            'consume challenge' => [CustomerVerificationChallenge::class, 'updating'],
            'create identity' => [User::class, 'creating'],
            'record login' => [User::class, 'updating'],
            'start customer session' => [CustomerSession::class, 'creating'],
        ];
    }

    #[DataProvider('rejectedWrites')]
    public function test_rejected_registration_writes_roll_back_the_identity_and_keep_the_proof(string $model, string $event): void
    {
        [$id, $code] = $this->challenge();
        $data = $this->registration($id, $code);
        $registration = app(CustomerRegistrationServiceInterface::class);
        $events = Model::getEventDispatcher();
        Model::setEventDispatcher(clone $events);
        try {
            $model::$event(static fn () => false);
            $registration->register($data);
            self::fail('Registration returned a session after a cancelled write.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not saved', $error->getMessage());
        } finally {
            Model::setEventDispatcher($events);
        }

        self::assertDatabaseCount('users', 0);
        self::assertSame(0, CustomerSession::count());
        self::assertNull(CustomerVerificationChallenge::sole()->consumed_at);
        self::assertNotEmpty($registration->register($data)['token']);
        self::assertSame(1, CustomerSession::count());
        self::assertNotNull(CustomerVerificationChallenge::sole()->consumed_at);
    }
}
