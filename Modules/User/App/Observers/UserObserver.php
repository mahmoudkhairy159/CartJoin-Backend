<?php

declare(strict_types=1);

namespace Modules\User\App\Observers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Validation\ValidationException;
use Modules\User\App\Contracts\CohortAcquisitionRepositoryInterface;
use Modules\User\App\Contracts\TenantCustomerRepositoryInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Models\User;
use Modules\User\App\Rules\GlobalCustomerIdentity;

class UserObserver
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly CohortAcquisitionRepositoryInterface $cohorts,
        private readonly TenantCustomerRepositoryInterface $customers,
    ) {}

    public function creating(User $user): void
    {
        if (empty($user->username)) {
            $user->username = $this->generateUniqueUsername($user->name);
        }

        $this->normalizePhone($user);
        $this->validateIdentities($user);
    }

    public function created(User $user): void
    {
        $this->cohorts->registration($user);
        if ($user->tenant_id !== null && ! $user->is_guest) {
            app(TenantContextInterface::class)->central(function () use ($user): void {
                $relationship = $this->customers->ensureRelationship((int) $user->tenant_id, (int) $user->id);
                if ($relationship->wasRecentlyCreated && $user->wasRecentlyCreated) {
                    $this->customers->alignRegistrationDates($relationship, $user);
                }
            });
        }
    }

    public function updating(User $user): void
    {
        if ($user->isDirty('tenant_id')) {
            throw new \DomainException('Customer signup tenant cannot be reassigned.');
        }

        if ($user->isDirty('phone')) {
            $this->normalizePhone($user);
        }
        if ($user->isDirty(['email', 'username', 'phone', 'normalized_phone'])) {
            $this->validateIdentities($user);
        }
    }

    public function updated(User $user): void
    {
        if ($user->wasChanged('is_guest') && ! $user->is_guest) {
            $this->created($user);
        }
    }

    private function validateIdentities(User $user): void
    {
        $rule = new GlobalCustomerIdentity($user->exists ? (int) $user->id : null);
        foreach (['email', 'username', 'phone', 'normalized_phone'] as $field) {
            $rule->validate($field, $user->getAttribute($field), function ($message) use ($field): void {
                throw ValidationException::withMessages([$field => $message]);
            });
        }
    }

    private function normalizePhone(User $user): void
    {
        if (! $user->phone) {
            return;
        }

        $normalized = PhoneNormalizer::normalizePhone($user->phone);
        $user->phone = $normalized;
        $user->normalized_phone = $normalized;
    }

    private function generateUniqueUsername(string $name): string
    {
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $baseUsername = preg_replace('/\s+/', '_', trim($baseUsername));

        if (strlen($baseUsername) < 6) {
            $baseUsername .= '_admin';
        }

        $baseUsername = substr($baseUsername, 0, 250);

        $username = $baseUsername;
        $counter = 1;

        while ($this->userRepository->findByIdentity($username)) {
            $suffix = '_'.$counter;
            $maxLength = 256 - strlen($suffix);
            $username = substr($baseUsername, 0, $maxLength).$suffix;
            $counter++;
        }

        return $username;
    }
}
