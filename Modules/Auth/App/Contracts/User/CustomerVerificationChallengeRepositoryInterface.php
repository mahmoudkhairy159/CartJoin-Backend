<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

use Modules\Auth\App\Models\CustomerVerificationChallenge;

interface CustomerVerificationChallengeRepositoryInterface
{
    public function lockDestination(string $destination, string $hash, int $purpose): CustomerVerificationChallenge;

    public function lockPublic(string $id, int $purpose): ?CustomerVerificationChallenge;

    public function lockRecovery(string $hash, int $purpose): ?CustomerVerificationChallenge;

    public function lockId(int $id): ?CustomerVerificationChallenge;

    public function pruneExpired(): int;

    public function persist(CustomerVerificationChallenge $challenge, array $changes = []): void;
}
