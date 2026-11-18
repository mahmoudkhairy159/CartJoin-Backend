<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\User;

interface CentralCustomerRegistrationInterface
{
    public function createVerifiedPhoneCustomer(string $phone, string $name, string $password, string $locale = 'en'): User;

    /** @return array{id: int, token_version: int}|null */
    public function recoveryCustomer(string $identity): ?array;

    public function resetVerifiedPassword(int $userId, int $expectedTokenVersion, string $identity, string $password): bool;
}
