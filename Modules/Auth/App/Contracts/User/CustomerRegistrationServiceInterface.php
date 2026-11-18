<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

interface CustomerRegistrationServiceInterface
{
    public function requestChallenge(string $phone, string $ip, string $locale = 'en'): array;

    public function register(array $data): array;

    public function deliver(int $challengeId): void;

    public function pruneExpired(): int;
}
