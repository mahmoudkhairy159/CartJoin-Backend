<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Modules\User\App\Contracts\CentralCustomerRegistrationInterface;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\OtpRepository;
use Modules\User\App\Repositories\UserRepository;

final readonly class CentralCustomerRegistrationService implements CentralCustomerRegistrationInterface
{
    public function __construct(private UserRepository $users, private TenantContextInterface $context, private OtpRepository $otps) {}

    public function createVerifiedPhoneCustomer(string $phone, string $name, #[\SensitiveParameter] string $password, string $locale = 'en'): User
    {
        return $this->context->central(fn () => $this->users->create([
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

        return $user && $user->is_active && ! $user->blocked && ! $user->is_guest
            ? ['id' => (int) $user->id, 'token_version' => (int) $user->token_version] : null;
    }

    public function resetVerifiedPassword(int $userId, int $expectedTokenVersion, string $identity, #[\SensitiveParameter] string $password): bool
    {
        $user = $this->users->lockCentralCustomer($userId);
        if (! $user || ! $user->is_active || $user->blocked || $user->is_guest || (int) $user->token_version !== $expectedTokenVersion) {
            return false;
        }
        $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
        if ($isEmail ? mb_strtolower(trim((string) $user->email)) !== $identity
            : PhoneNormalizer::normalizePhone((string) $user->phone) !== $identity) {
            return false;
        }
        $user->forceFill([
            'password' => $password, 'must_change_password' => 0, 'login_attempts' => 0,
            'last_failed_login_at' => null, 'verified_at' => now(),
            ...($isEmail ? [] : ['phone_verified_at' => now()]),
        ]);

        if (! $user->save()) {
            return false;
        }
        $this->otps->deleteAllByUserId($userId);

        return true;
    }
}
