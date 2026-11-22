<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

interface GlobalCustomerRecoveryServiceInterface
{
    public function requestRecovery(string $identity, string $ip, string $locale = 'en'): void;

    public function requestSetupInvitation(int $userId, string $phone, string $ip, string $locale = 'en'): void;

    public function verifyRecovery(string $identity, string $code): bool;

    public function reset(array $data): void;
}
