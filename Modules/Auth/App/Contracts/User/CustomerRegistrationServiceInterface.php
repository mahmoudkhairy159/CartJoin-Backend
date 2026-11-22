<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

use Modules\Auth\App\Enums\OtpPurpose;

interface CustomerRegistrationServiceInterface
{
    public function requestChallenge(string $phone, string $ip, string $locale = 'en'): array;

    public function register(array $data): array;

    public function requestContactChange(int $userId, int $tokenVersion, array $data, string $ip, string $locale, OtpPurpose $purpose): array;

    public function confirmContactChange(int $userId, int $tokenVersion, array $data, OtpPurpose $purpose): void;

    public function deliver(int $challengeId, ?string $issuanceId = null): void;

    public function pruneExpired(): int;
}
