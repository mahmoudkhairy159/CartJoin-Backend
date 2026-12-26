<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface MerchantOnboardingServiceInterface
{
    public function submit(array $data): MerchantApplication;

    public function lookupStatus(string $reference, string $phone): int;

    public function applications(?int $status = null, int $perPage = 20);

    public function approve(int $id, int $planId, int $reviewerId, string $notes, ?int $revision = null, ?string $duplicateOverride = null): MerchantApplication;

    /** @return array{tenant: Tenant, onboarding: array, owner_setup_reference: string} */
    public function provisionFromPlatform(array $data, int $reviewerId, string $idempotencyKey): array;

    public function reject(int $id, int $reviewerId, string $notes, ?int $revision = null): MerchantApplication;

    public function requestCorrections(int $id, int $reviewerId, int $revision, string $notes): MerchantApplication;

    public function linkDuplicate(int $id, int $reviewerId, int $revision, string $notes): MerchantApplication;

    public function claim(int $id, int $reviewerId, int $revision): MerchantApplication;

    public function reviews(int $id): array;

    public function readiness(int $tenantId): array;

    public function launch(int $tenantId, TenantAdmin $actor): array;
}
