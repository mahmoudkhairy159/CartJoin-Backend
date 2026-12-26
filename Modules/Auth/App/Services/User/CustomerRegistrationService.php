<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\CoreConfigValue;
use App\Support\PhoneNormalizer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
    public const CHALLENGE_RESEND_SECONDS = 60;

    private const CHALLENGE_EXPIRY_SECONDS = 300;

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
        if (! CoreConfigValue::bool('auth_user_phone_login_enabled')
            || ! $this->delivery->available($phone)) {
            throw new HttpException(503, __('auth::customer.delivery_unavailable'));
        }
        $challenge = $this->issue($phone, OtpPurpose::RegisterVerification->value, null, $locale);
        if ($challenge === null) {
            throw new TooManyRequestsHttpException(self::CHALLENGE_RESEND_SECONDS, __('auth::customer.wait'));
        }

        return ['challenge_id' => $challenge->public_id, 'expires_in_seconds' => self::CHALLENGE_EXPIRY_SECONDS, 'resend_after_seconds' => self::CHALLENGE_RESEND_SECONDS];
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
                $this->challenges->persist($challenge, ['consumed_at' => now(), 'code_hash' => null]);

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
        $customer = $this->customers->recoveryCustomer($identity);
        $purpose = ($customer['setup_required'] ?? false) ? OtpPurpose::AccountSetup : OtpPurpose::PasswordReset;
        $this->issue($identity, $purpose->value, $customer, $locale);
    }

    public function requestSetupInvitation(int $userId, string $phone, string $ip, string $locale = 'en'): void
    {
        $phone = $this->normalizeIdentity($phone);
        $this->throttle($phone, $ip, OtpPurpose::PasswordReset->value);
        $customer = $this->customers->recoveryCustomer($phone);
        if (! $customer || $customer['id'] !== $userId || ! $customer['setup_required']) {
            throw new HttpException(409, __('auth::customer.setup_unavailable'));
        }
        if (! $this->delivery->available($phone)) {
            throw new HttpException(503, __('auth::customer.delivery_unavailable'));
        }
        if ($this->issue($phone, OtpPurpose::AccountSetup->value, $customer, $locale) === null) {
            throw new TooManyRequestsHttpException(self::CHALLENGE_RESEND_SECONDS, __('auth::customer.wait'));
        }
    }

    public function verifyRecovery(string $identity, #[\SensitiveParameter] string $code): bool
    {
        $identity = $this->normalizeIdentity($identity);

        return DB::transaction(fn (): bool => $this->check($this->lockCurrentRecovery($identity), $code), 3);
    }

    public function requestContactChange(int $userId, int $tokenVersion, #[\SensitiveParameter] array $data, string $ip, string $locale, OtpPurpose $purpose): array
    {
        $destination = match ($purpose) {
            OtpPurpose::PhoneChange => PhoneNormalizer::normalizePhone($data['phone'])
                ?? throw ValidationException::withMessages(['phone' => __('auth::customer.invalid_phone')]),
            OtpPurpose::EmailChange => mb_strtolower(trim($data['email'])),
            default => throw new \InvalidArgumentException('Invalid contact change purpose.'),
        };
        if ($purpose === OtpPurpose::EmailChange && filter_var($destination, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => __('validation.email', ['attribute' => 'email'])]);
        }
        $this->throttle($destination, $ip, $purpose->value);
        if (! DB::transaction(fn () => $this->customers->changeableCustomer($userId, $tokenVersion, $destination, $data['current_password']))) {
            throw ValidationException::withMessages(['current_password' => __('auth::customer.contact_change_unavailable')]);
        }
        if (! $this->delivery->available($destination)) {
            throw new HttpException(503, __('auth::customer.delivery_unavailable'));
        }
        $challenge = $this->issue($destination, $purpose->value, ['id' => $userId, 'token_version' => $tokenVersion], $locale);
        if ($challenge === null) {
            throw new TooManyRequestsHttpException(self::CHALLENGE_RESEND_SECONDS, __('auth::customer.wait'));
        }

        return ['challenge_id' => $challenge->public_id, 'expires_in_seconds' => self::CHALLENGE_EXPIRY_SECONDS, 'resend_after_seconds' => self::CHALLENGE_RESEND_SECONDS];
    }

    public function confirmContactChange(int $userId, int $tokenVersion, #[\SensitiveParameter] array $data, OtpPurpose $purpose): void
    {
        if (! in_array($purpose, [OtpPurpose::PhoneChange, OtpPurpose::EmailChange], true)) {
            throw new \InvalidArgumentException('Invalid contact change purpose.');
        }
        try {
            $changed = DB::transaction(function () use ($userId, $tokenVersion, $data, $purpose): bool {
                $challenge = $this->challenges->lockPublic($data['challenge_id'], $purpose->value);
                if (! $challenge || (int) $challenge->user_id !== $userId
                    || (int) $challenge->user_token_version !== $tokenVersion || ! $this->check($challenge, $data['code'])) {
                    return false;
                }
                $user = $this->customers->changeableCustomer($userId, $tokenVersion, $challenge->destination, $data['current_password']);
                if ($user === null) {
                    return false;
                }
                $this->customers->updateVerifiedContact($user, $challenge->destination);
                $this->challenges->persist($challenge, ['consumed_at' => now(), 'code_hash' => null]);

                return true;
            }, 3);
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }
            throw ValidationException::withMessages([$purpose === OtpPurpose::PhoneChange ? 'phone' : 'email' => __('auth::customer.account_unavailable')]);
        }
        if (! $changed) {
            $this->invalidCode();
        }
    }

    public function reset(#[\SensitiveParameter] array $data): void
    {
        $identity = $this->normalizeIdentity($data['identity']);
        $valid = DB::transaction(function () use ($identity, $data): bool {
            $challenge = $this->lockCurrentRecovery($identity);
            if (! $this->check($challenge, $data['code'])) {
                return false;
            }
            if (! $this->customers->resetVerifiedPassword(
                (int) $challenge->user_id, (int) $challenge->user_token_version, $identity, $data['password'],
                $challenge->purpose === OtpPurpose::AccountSetup->value,
            )) {
                return false;
            }
            $this->challenges->persist($challenge, ['consumed_at' => now(), 'code_hash' => null]);

            return true;
        }, 3);
        if (! $valid) {
            $this->invalidCode();
        }
    }

    private function lockCurrentRecovery(string $identity): ?CustomerVerificationChallenge
    {
        $customer = $this->customers->recoveryCustomer($identity);
        if ($customer === null) {
            return null;
        }

        $purpose = $customer['setup_required'] ? OtpPurpose::AccountSetup : OtpPurpose::PasswordReset;
        $challenge = $this->challenges->lockRecovery($this->hashDestination($identity), $purpose->value);

        return $challenge && (int) $challenge->user_id === $customer['id']
            && (int) $challenge->user_token_version === $customer['token_version'] ? $challenge : null;
    }

    public function deliver(int $challengeId, ?string $issuanceId = null): void
    {
        $payload = DB::transaction(function () use ($challengeId, $issuanceId): ?array {
            $challenge = $this->challenges->lockId($challengeId);
            if (! $challenge || ($issuanceId !== null && $challenge->public_id !== $issuanceId)
                || $challenge->delivery_started_at || $challenge->consumed_at || $challenge->expires_at->isPast()) {
                return null;
            }
            $challenge->delivery_started_at = now();
            if (in_array($challenge->purpose, [OtpPurpose::PhoneChange->value, OtpPurpose::EmailChange->value], true)) {
                if ($this->customers->changeableCustomer((int) $challenge->user_id, (int) $challenge->user_token_version, $challenge->destination) === null) {
                    $this->challenges->persist($challenge);

                    return null;
                }
            } elseif ($challenge->purpose !== OtpPurpose::RegisterVerification->value) {
                $customer = $this->customers->recoveryCustomer($challenge->destination);
                if (! $customer || (int) $challenge->user_id !== $customer['id']
                    || (int) $challenge->user_token_version !== $customer['token_version']
                    || $customer['setup_required'] !== ($challenge->purpose === OtpPurpose::AccountSetup->value)) {
                    $this->challenges->persist($challenge);

                    return null;
                }
            }
            $code = (string) random_int(100000, 999999);
            $challenge->code_hash = OtpHash::make($code);
            $this->challenges->persist($challenge);

            return [$challenge->public_id, $challenge->purpose, $challenge->destination, $code, $challenge->locale->toLocaleEnum()->value];
        }, 3);
        if ($payload === null) {
            return;
        }
        [$publicId, $purpose, $destination, $code, $locale] = $payload;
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
        if (! $delivered) {
            Log::warning('Customer verification delivery failed.', [
                'purpose' => $purpose,
                'channel' => filter_var($destination, FILTER_VALIDATE_EMAIL) ? 'email' : 'sms',
            ]);
        }
        DB::transaction(function () use ($publicId, $purpose, $delivered): void {
            $challenge = $this->challenges->lockPublic($publicId, $purpose);
            if ($challenge && ! $challenge->consumed_at) {
                $this->challenges->persist($challenge, $delivered ? ['delivered_at' => now()] : ['code_hash' => null]);
            }
        }, 3);
    }

    private function issue(string $destination, int $purpose, ?array $customer, string $locale): ?CustomerVerificationChallenge
    {
        return DB::transaction(function () use ($destination, $purpose, $customer, $locale): ?CustomerVerificationChallenge {
            $challenge = $this->challenges->lockDestination($destination, $this->hashDestination($destination), $purpose);
            if ($challenge->issued_at->gt(now()->subSeconds(self::CHALLENGE_RESEND_SECONDS))) {
                return null;
            }
            $this->challenges->persist($challenge, [
                'public_id' => (string) Str::uuid(), 'destination' => $destination, 'user_id' => $customer['id'] ?? null,
                'user_token_version' => $customer['token_version'] ?? null,
                'locale' => $locale === 'ar' ? PreferredLanguageEnum::Arabic : PreferredLanguageEnum::English,
                'code_hash' => null, 'attempts' => 0, 'expires_at' => now()->addSeconds(self::CHALLENGE_EXPIRY_SECONDS), 'issued_at' => now(),
                'consumed_at' => null, 'delivery_started_at' => null, 'delivered_at' => null,
            ]);
            DeliverCustomerVerificationChallenge::dispatch((int) $challenge->id, $challenge->public_id)->afterCommit();

            return $challenge;
        }, 3);
    }

    private function check(?CustomerVerificationChallenge $challenge, #[\SensitiveParameter] string $code): bool
    {
        if (! $challenge || $challenge->consumed_at || $challenge->expires_at->isPast() || $challenge->attempts >= 5 || ! $challenge->delivered_at) {
            return false;
        }
        if (! OtpHash::matches($code, $challenge->code_hash)) {
            $this->challenges->persist($challenge, ['attempts' => $challenge->attempts + 1]);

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
