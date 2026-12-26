<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\User\App\Contracts\CentralCustomerRegistrationInterface;
use Modules\User\App\Contracts\OtpRepositoryInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Models\User;
use Modules\User\App\Rules\GlobalCustomerIdentity;

final readonly class CentralCustomerRegistrationService implements CentralCustomerRegistrationInterface
{
    public function __construct(private UserRepositoryInterface $users, private TenantContextInterface $context, private OtpRepositoryInterface $otps) {}

    public function createVerifiedPhoneCustomer(string $phone, string $name, #[\SensitiveParameter] string $password, string $locale = 'en'): User
    {
        return $this->context->central(fn () => $this->users->registerCentralCustomer([
            'phone' => $phone, 'normalized_phone' => $phone, 'name' => $name,
            // Avoid unverified, user-selected aliases and name-dependent identity collisions.
            'username' => 'customer_'.bin2hex(random_bytes(12)),
            'password' => $password, 'tenant_id' => null, 'is_guest' => 0,
            'is_active' => 1, 'blocked' => 0, 'must_change_password' => 0,
            'verified_at' => now(), 'phone_verified_at' => now(), 'registered_from' => 'platform',
            'preferable_language' => $locale === 'ar' ? 'ar' : 'en',
        ]));
    }

    public function recoveryCustomer(string $identity): ?array
    {
        $user = $this->users->findByIdentity($identity);

        if (! $user || ! $user->is_active || $user->blocked || $user->is_guest || ! $this->matchesDestination($user, $identity)) {
            return null;
        }

        return ['id' => (int) $user->id, 'token_version' => (int) $user->token_version, 'setup_required' => (bool) $user->must_change_password];
    }

    public function resetVerifiedPassword(int $userId, int $expectedTokenVersion, string $identity, #[\SensitiveParameter] string $password, bool $setupRequired = false): bool
    {
        $user = $this->users->lockCentralCustomer($userId);
        if (! $user || ! $user->is_active || $user->blocked || $user->is_guest
            || (int) $user->token_version !== $expectedTokenVersion || (bool) $user->must_change_password !== $setupRequired
            || ! $this->matchesDestination($user, $identity)) {
            return false;
        }
        $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
        $user->forceFill([
            'password' => $password, 'must_change_password' => 0, 'login_attempts' => 0,
            'last_failed_login_at' => null, 'verified_at' => now(),
            ...($isEmail ? ['email_verified_at' => now()] : ['phone_verified_at' => now()]),
        ]);

        if (! $user->save()) {
            return false;
        }
        $this->otps->deleteAllByUserId($userId);
        $user->fcmTokens()->delete();
        app(AuditLogServiceInterface::class)->recordTransactional(null, 'customer.password_recovered', $user, [], $user);

        return true;
    }

    private function matchesDestination(User $user, string $identity): bool
    {
        if (filter_var($identity, FILTER_VALIDATE_EMAIL)) {
            return ! $user->must_change_password && mb_strtolower(trim((string) $user->email)) === $identity;
        }

        return PhoneNormalizer::normalizePhone($user->phone) === $identity;
    }

    public function changeableCustomer(int $userId, int $tokenVersion, string $destination, #[\SensitiveParameter] ?string $password = null): ?User
    {
        $user = $this->users->lockCentralCustomer($userId);
        if (! $user || ! $user->is_active || $user->blocked || $user->is_guest || $user->must_change_password
            || $user->deleted_by_user_at !== null || (int) $user->token_version !== $tokenVersion
            || $this->matchesDestination($user, $destination)
            || ($password !== null && ! Hash::check($password, $user->password))) {
            return null;
        }
        if ($password !== null) {
            $this->assertContactAvailable($user, $destination);
        }

        return $user;
    }

    public function updateVerifiedContact(User $user, string $destination): void
    {
        $field = filter_var($destination, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user->forceFill([
            $field => $destination,
            $field.'_verified_at' => now(),
            'verified_at' => $user->verified_at ?? now(),
            'token_version' => (int) $user->token_version + 1,
        ])->saveOrFail();
        $this->otps->deleteAllByUserId((int) $user->id);
        $user->fcmTokens()->delete();
        app(AuditLogServiceInterface::class)->recordTransactional(null, 'customer.'.$field.'_changed', $user, [], $user);
    }

    private function assertContactAvailable(User $user, string $destination): void
    {
        $field = filter_var($destination, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        (new GlobalCustomerIdentity((int) $user->id))->validate($field, $destination, function () use ($field): never {
            throw ValidationException::withMessages([$field => __('auth::customer.account_unavailable')]);
        });
    }
}
