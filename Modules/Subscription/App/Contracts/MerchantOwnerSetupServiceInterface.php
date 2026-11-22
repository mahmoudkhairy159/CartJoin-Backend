<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

interface MerchantOwnerSetupServiceInterface
{
    public function challenge(string $reference, string $phone): array;

    public function complete(string $reference, string $phone, string $challengeId, string $code, string $password): array;

    public function deliver(int $tenantId, int $setupId, string $challengeId, string $code): void;
}
