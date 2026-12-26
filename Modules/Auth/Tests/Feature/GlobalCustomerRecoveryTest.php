<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Auth\App\Contracts\User\CustomerRegistrationServiceInterface;
use Modules\Auth\App\Contracts\User\CustomerSocialLinkInterface;
use Modules\Auth\App\Contracts\User\GlobalCustomerRecoveryServiceInterface;
use Modules\Auth\App\Contracts\VerifiedCustomerSocialLinkRepositoryInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Models\CustomerVerificationChallenge;
use Modules\Auth\App\Models\VerifiedCustomerSocialLink;
use Modules\Auth\App\Services\User\CustomerVerificationEmailOutbox;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Modules\User\App\Contracts\CentralCustomerRegistrationInterface;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\OtpRepository;
use Tests\TestCase;

final class GlobalCustomerRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/platform/v1/customer';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true, 'notification.test_sms_enabled' => true]);
        Queue::fake();
        Http::preventStrayRequests();
        $this->customer = User::factory()->create(['tenant_id' => null, 'phone' => '201099880091', 'password' => 'Original@123']);
    }

    public function test_neutral_reset_revokes_existing_sessions_and_other_reset_proofs_without_creating_store_memberships(): void
    {
        $oldToken = $this->postJson(self::BASE.'/login', ['identity' => $this->customer->phone, 'password' => 'Original@123'])->assertOk()->json('data.token');
        Auth::forgetGuards();
        app(OtpRepository::class)->storeOtp($this->customer->id, '729143', now()->addMinutes(5), OtpPurpose::PasswordReset->value, $this->customer->phone, 5);
        $code = $this->requestCode();
        $this->postJson(self::BASE.'/reset-password', $this->resetData($code))->assertOk()->assertJsonMissingPath('data.token');
        self::assertTrue(Hash::check('Replacement@123', $this->customer->fresh()->password));
        self::assertSame(2, $this->customer->fresh()->token_version);
        self::assertNull($this->customer->fresh()->tenant_id);
        self::assertDatabaseCount('tenant_customers', 0);
        self::assertDatabaseCount('o_t_ps', 0);
        Auth::forgetGuards();
        $this->withToken($oldToken)->getJson(self::BASE.'/session')->assertUnauthorized();
        Auth::forgetGuards();
        $this->postJson(self::BASE.'/reset-password', $this->resetData($code))->assertUnprocessable();
    }

    public function test_known_unknown_and_disabled_recovery_have_equal_public_response(): void
    {
        $known = $this->postJson(self::BASE.'/forgot-password', ['identity' => $this->customer->phone])->assertOk();
        $unknown = $this->postJson(self::BASE.'/forgot-password', ['identity' => '201099880092'])->assertOk();
        self::assertSame($known->json(), $unknown->json());
        $this->travel(61)->seconds();
        config(['notification.test_sms_enabled' => false]);
        $disabled = $this->postJson(self::BASE.'/forgot-password', ['identity' => $this->customer->phone])->assertOk();
        self::assertSame($known->json(), $disabled->json());
        Http::assertNothingSent();
    }

    public function test_ambiguous_legacy_email_cannot_issue_a_recovery_proof_or_change_either_account(): void
    {
        config(['auth.test_customer_email_enabled' => true]);
        $other = User::factory()->create(['tenant_id' => null, 'email' => 'other-legacy@example.test']);
        // A retained legacy cross-field collision is legal under per-column
        // indexes; ordinary model writes correctly reject introducing it.
        DB::table('users')->where('id', $this->customer->id)->update(['email' => 'shared-legacy@example.test']);
        DB::table('users')->where('id', $other->id)->update(['username' => 'shared-legacy@example.test']);
        $before = DB::table('users')->orderBy('id')->get()->toJson();
        $ambiguous = $this->postJson(self::BASE.'/forgot-password', ['identity' => 'shared-legacy@example.test'])->assertOk();
        $unknown = $this->postJson(self::BASE.'/forgot-password', ['identity' => 'unknown-legacy@example.test'])->assertOk();
        self::assertSame($unknown->json(), $ambiguous->json());
        $challenge = CustomerVerificationChallenge::all()->sole(fn (CustomerVerificationChallenge $candidate): bool => $candidate->destination === 'shared-legacy@example.test');
        self::assertNull($challenge->user_id);
        app(CustomerRegistrationServiceInterface::class)->deliver((int) $challenge->id);
        self::assertNull($challenge->fresh()->code_hash);
        self::assertNull($challenge->fresh()->delivered_at);
        self::assertNull(app(CustomerVerificationEmailOutbox::class)->read('shared-legacy@example.test'));
        $this->postJson(self::BASE.'/reset-password', [
            'identity' => 'shared-legacy@example.test', 'code' => '123456',
            'password' => 'Replacement@123', 'password_confirmation' => 'Replacement@123',
        ])->assertUnprocessable();
        self::assertSame($before, DB::table('users')->orderBy('id')->get()->toJson());
        self::assertDatabaseCount('tenant_customers', 0);
        Http::assertNothingSent();
    }

    public function test_wrong_attempts_remain_and_recovery_proof_cannot_be_used_to_register(): void
    {
        $code = $this->requestCode();
        $challenge = CustomerVerificationChallenge::sole();
        $this->postJson(self::BASE.'/register', [
            'challenge_id' => $challenge->public_id, 'code' => $code, 'name' => 'Attacker',
            'password' => 'Replacement@123', 'password_confirmation' => 'Replacement@123',
        ])->assertUnprocessable();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::BASE.'/reset-password', $this->resetData($code === '100000' ? '100001' : '100000'))->assertUnprocessable();
        }
        self::assertSame(5, $challenge->fresh()->attempts);
        $this->postJson(self::BASE.'/reset-password', $this->resetData($code))->assertUnprocessable();
        self::assertTrue(Hash::check('Original@123', $this->customer->fresh()->password));
    }

    public function test_blocked_account_is_not_revived_by_a_previously_issued_code(): void
    {
        $code = $this->requestCode();
        $this->customer->update(['blocked' => 1]);
        $this->postJson(self::BASE.'/reset-password', $this->resetData($code))->assertUnprocessable();
        self::assertSame(1, (int) $this->customer->fresh()->blocked);
        self::assertTrue(Hash::check('Original@123', $this->customer->fresh()->password));
    }

    public function test_password_change_invalidates_preexisting_global_recovery_code(): void
    {
        $code = $this->requestCode();
        $this->customer->update(['password' => 'ChangedElsewhere@123']);
        $this->postJson(self::BASE.'/reset-password', $this->resetData($code))->assertUnprocessable();
        self::assertTrue(Hash::check('ChangedElsewhere@123', $this->customer->fresh()->password));
    }

    public function test_failed_password_commit_rolls_back_proof_and_credentials_and_can_retry(): void
    {
        $code = $this->requestCode();
        $real = app(CentralCustomerRegistrationInterface::class);
        $mock = \Mockery::mock(CentralCustomerRegistrationInterface::class);
        $mock->shouldReceive('recoveryCustomer')->once()->andReturnUsing($real->recoveryCustomer(...));
        $mock->shouldReceive('resetVerifiedPassword')->once()->andReturnUsing(function (...$args) use ($real): never {
            self::assertTrue($real->resetVerifiedPassword(...$args));
            throw new \RuntimeException('Synthetic reset commit failure');
        });
        $this->app->instance(CentralCustomerRegistrationInterface::class, $mock);
        $this->postJson(self::BASE.'/reset-password', $this->resetData($code))->assertStatus(500);
        self::assertTrue(Hash::check('Original@123', $this->customer->fresh()->password));
        self::assertSame(1, $this->customer->fresh()->token_version);
        self::assertNull(CustomerVerificationChallenge::sole()->consumed_at);
        $this->app->instance(CentralCustomerRegistrationInterface::class, $real);
        app(GlobalCustomerRecoveryServiceInterface::class)->reset($this->resetData($code));
        self::assertTrue(Hash::check('Replacement@123', $this->customer->fresh()->password));
    }

    public function test_phone_proof_never_targets_a_replacement_number_and_deleted_account_stays_deleted(): void
    {
        $code = $this->requestCode();
        $this->customer->update(['phone' => '201099880093']);
        $this->postJson(self::BASE.'/reset-password', $this->resetData($code))->assertUnprocessable();
        $this->customer->update(['deleted_by_user_at' => now()]);
        $this->postJson(self::BASE.'/reset-password', $this->resetData($code))->assertUnprocessable();
        self::assertTrue(Hash::check('Original@123', $this->customer->password));
    }

    public function test_email_recovery_is_explicit_mail_delivery_and_does_not_verify_phone(): void
    {
        config(['auth.test_customer_email_enabled' => true]);
        $this->postJson(self::BASE.'/forgot-password', ['identity' => $this->customer->email])->assertOk();
        // Explicit encrypted local simulation; no SMTP or code-bearing queued payload.
        $challenge = CustomerVerificationChallenge::sole();
        app(CustomerRegistrationServiceInterface::class)->deliver((int) $challenge->id);
        $body = app(CustomerVerificationEmailOutbox::class)->read($this->customer->email)['message'];
        preg_match('/\b(\d{6})\b/', $body, $matches);
        self::assertNotEmpty($matches[1]);
        $this->postJson(self::BASE.'/reset-password', [...$this->resetData($matches[1]), 'identity' => mb_strtoupper($this->customer->email)])->assertOk();
        self::assertTrue(Hash::check('Replacement@123', $this->customer->fresh()->password));
        Http::assertNothingSent();
    }

    public function test_production_cannot_send_or_read_test_email_even_if_flagged_or_smtp_configured(): void
    {
        config(['auth.test_customer_email_enabled' => true, 'mail.default' => 'smtp']);
        $this->app->instance('env', 'production');
        $outbox = app(CustomerVerificationEmailOutbox::class);
        self::assertFalse($outbox->send($this->customer->email, '729143'));
        $this->postJson(self::BASE.'/forgot-password', ['identity' => $this->customer->email])->assertOk();
        self::assertDatabaseCount('customer_verification_challenges', 0);
        $this->expectException(\RuntimeException::class);
        $outbox->read($this->customer->email);
    }

    public function test_email_outbox_is_encrypted_short_lived_and_has_no_public_reader(): void
    {
        config(['auth.test_customer_email_enabled' => true]);
        $outbox = app(CustomerVerificationEmailOutbox::class);
        self::assertTrue($outbox->send($this->customer->email, '729143'));
        $key = 'customer-verification:test-email:'.hash_hmac('sha256', mb_strtolower($this->customer->email), (string) config('app.key'));
        self::assertStringNotContainsString('729143', Cache::get($key));
        $this->travel(301)->seconds();
        self::assertNull($outbox->read($this->customer->email));
        $this->getJson(self::BASE.'/test-email')->assertNotFound();
    }

    private function requestCode(): string
    {
        $this->postJson(self::BASE.'/forgot-password', ['identity' => $this->customer->phone])->assertOk();
        $challenge = CustomerVerificationChallenge::where('purpose', OtpPurpose::PasswordReset->value)->firstOrFail();
        app(CustomerRegistrationServiceInterface::class)->deliver((int) $challenge->id);
        preg_match('/\b(\d{6})\b/', app(SmsTransportInterface::class)->readTestMessage($this->customer->phone)['message'], $matches);

        return $matches[1];
    }

    private function resetData(string $code): array
    {
        return ['identity' => '201099880091', 'code' => $code, 'password' => 'Replacement@123', 'password_confirmation' => 'Replacement@123'];
    }

    public function test_rejected_recovery_receipt_leaves_original_credentials_and_proof_for_retry(): void
    {
        $code = $this->requestCode();
        $events = CustomerVerificationChallenge::getEventDispatcher();
        CustomerVerificationChallenge::setEventDispatcher(clone $events);
        try {
            CustomerVerificationChallenge::updating(static fn () => false);
            app(GlobalCustomerRecoveryServiceInterface::class)->reset($this->resetData($code));
            self::fail('The rejected recovery receipt must abort the password change.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not saved', $error->getMessage());
        } finally {
            CustomerVerificationChallenge::setEventDispatcher($events);
        }
        self::assertTrue(Hash::check('Original@123', $this->customer->fresh()->password));
        self::assertNull(CustomerVerificationChallenge::sole()->consumed_at);
        app(GlobalCustomerRecoveryServiceInterface::class)->reset($this->resetData($code));
        self::assertTrue(Hash::check('Replacement@123', $this->customer->fresh()->password));
    }

    public function test_unlink_does_not_acknowledge_a_cancelled_social_identity_removal(): void
    {
        $this->customer->refresh();
        $links = app(VerifiedCustomerSocialLinkRepositoryInterface::class);
        $links->link($this->customer->id, hash('sha256', 'subject'));
        $service = app(CustomerSocialLinkInterface::class);
        $events = VerifiedCustomerSocialLink::getEventDispatcher();
        VerifiedCustomerSocialLink::setEventDispatcher(clone $events);
        try {
            VerifiedCustomerSocialLink::deleting(static fn () => false);
            $service->unlink($this->customer, 'Original@123');
            self::fail('The rejected delete must abort unlinking.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not removed', $error->getMessage());
        } finally {
            VerifiedCustomerSocialLink::setEventDispatcher($events);
        }
        self::assertNotNull($links->forUser($this->customer->id));
        $service->unlink($this->customer, 'Original@123');
        self::assertNull($links->forUser($this->customer->id));
    }

    public function test_successful_login_clears_failure_recorded_between_credential_check_and_customer_lock(): void
    {
        $events = User::getEventDispatcher();
        User::setEventDispatcher(clone $events);
        $attempted = false;
        try {
            User::retrieved(function (User $customer) use (&$attempted): void {
                if (! $attempted && $customer->is($this->customer)) {
                    $attempted = true;
                    DB::table('users')->where('id', $customer->id)->update([
                        'login_attempts' => 1, 'last_failed_login_at' => now(),
                    ]);
                }
            });
            $this->postJson(self::BASE.'/login', [
                'identity' => $this->customer->phone, 'password' => 'Original@123',
            ])->assertOk();
        } finally {
            User::setEventDispatcher($events);
        }

        self::assertTrue($attempted);
        self::assertSame(0, (int) $this->customer->fresh()->login_attempts);
        self::assertNull($this->customer->fresh()->last_failed_login_at);
    }
}
