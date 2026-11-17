<?php

declare(strict_types=1);

namespace Modules\User\App\Observers;

use App\Support\PhoneNormalizer;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\UserRepository;

class UserObserver
{
    public function __construct(
        private UserRepository $userRepository,
    ) {}

    public function creating(User $user): void
    {
        if (empty($user->username)) {
            $user->username = $this->generateUniqueUsername($user->name);
        }

        $this->normalizePhone($user);
    }

    public function updating(User $user): void
    {
        if ($user->isDirty('tenant_id')) {
            throw new \DomainException('Customer signup tenant cannot be reassigned.');
        }

        if ($user->isDirty('phone')) {
            $this->normalizePhone($user);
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
