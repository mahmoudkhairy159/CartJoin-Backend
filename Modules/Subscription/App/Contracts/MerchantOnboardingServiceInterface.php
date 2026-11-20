<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Modules\Subscription\App\Models\MerchantApplication;

interface MerchantOnboardingServiceInterface
{
    public function submit(array $data): MerchantApplication;

    public function lookupStatus(string $reference, string $phone): int;

    public function applications(?int $status = null, int $perPage = 20);

    public function approve(int $id, int $planId, int $reviewerId, string $notes): MerchantApplication;

    public function reject(int $id, int $reviewerId, string $notes): MerchantApplication;

    public function readiness(int $tenantId): array;
}
