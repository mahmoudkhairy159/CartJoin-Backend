<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Tenant\App\Models\Tenant;

interface MerchantApplicationRepositoryInterface
{
    public function byKey(string $key): ?MerchantApplication;

    public function createApplication(array $data): MerchantApplication;

    public function lookupStatus(string $reference, string $phone): int;

    public function byReferenceAndPhone(string $reference, string $phone, bool $lock = false): ?MerchantApplication;

    public function registerOwnerSetup(MerchantApplication $application, int $ownerId): void;

    public function applications(?int $status = null, int $perPage = 20): LengthAwarePaginator;

    public function lockDuplicateGroup(string $key, int $exceptId): ?MerchantApplication;

    public function review(MerchantApplication $application, ?int $reviewerId, string $notes): void;

    public function reviews(int $id): array;

    public function lock(int $id): MerchantApplication;

    public function readiness(int $tenantId): array;

    public function markLaunched(Tenant $tenant): void;

    public function saveDecision(MerchantApplication $application, array $changes): void;
}
