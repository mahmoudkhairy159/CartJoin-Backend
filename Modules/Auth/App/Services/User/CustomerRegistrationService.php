<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\PhoneNormalizer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\Auth\App\Contracts\User\CustomerRegistrationServiceInterface;
use Modules\Auth\App\Contracts\User\CustomerVerificationChallengeRepositoryInterface;
use Modules\Auth\App\Contracts\User\CustomerVerificationDeliveryInterface;
use Modules\Auth\App\Contracts\User\GlobalCustomerRecoveryServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Jobs\DeliverCustomerVerificationChallenge;
use Modules\Auth\App\Models\CustomerVerificationChallenge;
use Modules\Auth\App\Support\OtpHash;
use Modules\User\App\Contracts\CentralCustomerRegistrationInterface;
use Modules\User\App\Enums\PreferredLanguageEnum;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final readonly class CustomerRegistrationService implements CustomerRegistrationServiceInterface, GlobalCustomerRecoveryServiceInterface
{
    public function __construct(
        private CustomerVerificationChallengeRepositoryInterface $challenges,
        private CustomerVerificationDeliveryInterface $delivery,
        private CentralCustomerRegistrationInterface $customers,
        private AuthServiceInterface $auth,
    ) {}

    public function requestChallenge(string $phone, string $ip, string $locale = 'en'): array
    {
        $phone = PhoneNormalizer::normalizePhone($phone);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('auth::customer.invalid_phone')]);
        }
        $this->throttle($phone, $ip, OtpPurpose::RegisterVerification->value);
        if (! $this->delivery->available($phone)) {
            throw new HttpException(503, __('auth::customer.delivery_unavailable'));
        }
        $challenge = $this->issue($phone, OtpPurpose::RegisterVerification->value, null, $locale);
        if ($challenge === null) {
            throw new TooManyRequestsHttpException(60, __('auth::customer.wait'));
        }

        return ['challenge_id' => $challenge->public_id, 'expires_in_seconds' => 300, 'resend_after_seconds' => 60];
    }

    public function pruneExpired(): int
    {
        return $this->challenges->pruneExpired();
    }

    public function register(#[\SensitiveParameter] array $data): array
    {
        try {
            $session = DB::transaction(function () use ($data): ?array {
                $challenge = $this->challenges->lockPublic($data['challenge_id'], OtpPurpose::RegisterVerification->value);
                if (! $this->check($challenge, $data['code'])) {
                    return null; // Commit failed-attempt counters before emitting the error.
                }
                $customer = $this->customers->createVerifiedPhoneCustomer($challenge->destination, $data['name'], $data['password'], $challenge->locale->toLocaleEnum()->value);
                $challenge->forceFill(['consumed_at' => now(), 'code_hash' => null])->save();

                return $this->auth->loginToPlatform(['identity' => $customer->phone, 'password' => $data['password']]);
            }, 3);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['phone' => __('auth::customer.account_unavailable')]);
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }
            throw ValidationException::withMessages(['phone' => __('auth::customer.account_unavailable')]);
        }
        if ($session === null) {
            $this->invalidCode();
        }

        return $session;
    }

    public function requestRecovery(string $identity, string $ip, string $locale = 'en'): void
    {
        $identity = $this->normalizeIdentity($identity);
        $this->throttle($identity, $ip, OtpPurpose::PasswordReset->value);
        // Same public result for unavailable delivery, unknown, blocked and deleted identities.
        if (! $this->delivery->available($identity)) {
            return;
        }
        $this->issue($identity, OtpPurpose::PasswordReset->value, $this->customers->recoveryCustomer($identity), $locale);
    }

    public function reset(#[\SensitiveParameter] array $data): void
    {
        $identity = $this->normalizeIdentity($data['identity']);
        $valid = DB::transaction(function () use ($identity, $data): bool {
            $challenge = $this->challenges->lockRecovery($this->hashDestination($identity), OtpPurpose::PasswordReset->value);
            if (! $this->check($challenge, $data['code'])) {
                return false;
            }
            if (! $challenge->user_id || ! $this->customers->resetVerifiedPassword((int) $challenge->user_id, (int) $challenge->user_token_version, $identity, $data['password'])) {
                return false;
            }
            $challenge->forceFill(['consumed_at' => now(), 'code_hash' => null])->save();

            return true;
        }, 3);
        if (! $valid) {
            $this->invalidCode();
        }
    }

    public function deliver(int $challengeId): void
    {
        $payload = DB::transaction(function () use ($challengeId): ?array {
            $challenge = $this->challenges->lockId($challengeId);
            if (! $challenge || $challenge->delivery_started_at || $challenge->consumed_at || $challenge->expires_at->isPast()) {
                return null;
            }
            $challenge->delivery_started_at = now();
            if ($challenge->purpose === OtpPurpose::PasswordReset->value && ! $challenge->user_id) {
                $challenge->save();

                return null;
            }
            $code = (string) random_int(100000, 999999);
            $challenge->code_hash = OtpHash::make($code);
            $challenge->save();

            return [$challenge->public_id, $challenge->destination, $code, $challenge->locale->toLocaleEnum()->value];
        }, 3);
        if ($payload === null) {
            return;
        }
        [$publicId, $destination, $code, $locale] = $payload;
        $previousLocale = app()->getLocale();
        try {
            app()->setLocale($locale);
            $delivered = $this->delivery->send($destination, $code);
        } catch (\Throwable) {
            // Provider exceptions may contain request bodies; never retain/log a code-bearing cause.
            $delivered = false;
        } finally {
            app()->setLocale($previousLocale);
        }
        DB::transaction(function () use ($publicId, $delivered): void {
            $challenge = $this->challenges->lockPublic($publicId, OtpPurpose::RegisterVerification->value)
                ?? $this->challenges->lockPublic($publicId, OtpPurpose::PasswordReset->value);
            if ($challenge && ! $challenge->consumed_at) {
                $challenge->forceFill($delivered ? ['delivered_at' => now()] : ['code_hash' => null])->save();
            }
        }, 3);
    }

    private function issue(string $destination, int $purpose, ?array $customer, string $locale): ?CustomerVerificationChallenge
    {
        return DB::transaction(function () use ($destination, $purpose, $customer, $locale): ?CustomerVerificationChallenge {
            $challenge = $this->challenges->lockDestination($destination, $this->hashDestination($destination), $purpose);
            if ($challenge->issued_at->gt(now()->subSeconds(60))) {
                return null;
            }
            $challenge->forceFill([
                'public_id' => (string) Str::uuid(), 'destination' => $destination, 'user_id' => $customer['id'] ?? null,
                'user_token_version' => $customer['token_version'] ?? null,
                'locale' => $locale === 'ar' ? PreferredLanguageEnum::Arabic : PreferredLanguageEnum::English,
                'code_hash' => null, 'attempts' => 0, 'expires_at' => now()->addSeconds(300), 'issued_at' => now(),
                'consumed_at' => null, 'delivery_started_at' => null, 'delivered_at' => null,
            ])->save();
            DeliverCustomerVerificationChallenge::dispatch((int) $challenge->id)->afterCommit();

            return $challenge;
        }, 3);
    }

    private function check(?CustomerVerificationChallenge $challenge, #[\SensitiveParameter] string $code): bool
    {
        if (! $challenge || $challenge->consumed_at || $challenge->expires_at->isPast() || $challenge->attempts >= 5 || ! $challenge->delivered_at) {
            return false;
        }
        if (! OtpHash::matches($code, $challenge->code_hash)) {
            $challenge->increment('attempts');

            return false;
        }

        return true;
    }

    private function throttle(string $destination, string $ip, int $purpose): void
    {
        foreach (['ip:'.hash('sha256', $ip) => 20, 'destination:'.$this->hashDestination($destination) => 5] as $key => $limit) {
            $key = 'global-customer:'.$purpose.':'.$key;
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw new TooManyRequestsHttpException(RateLimiter::availableIn($key), __('auth::customer.wait'));
            }
            RateLimiter::hit($key, 3600);
        }
    }

    private function hashDestination(string $destination): string
    {
        return hash_hmac('sha256', $destination, (string) config('app.key'));
    }

    private function normalizeIdentity(string $identity): string
    {
        return filter_var(trim($identity), FILTER_VALIDATE_EMAIL) ? mb_strtolower(trim($identity)) : (PhoneNormalizer::normalizePhone($identity) ?? '');
    }

    private function invalidCode(): never
    {
        throw ValidationException::withMessages(['code' => __('auth::customer.invalid_code')]);
    }
}
