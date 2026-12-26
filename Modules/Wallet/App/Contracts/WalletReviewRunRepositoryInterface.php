<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface WalletReviewRunRepositoryInterface
{
    public function page(?int $tenant, int $number): LengthAwarePaginator;

    public function byPublicId(?int $tenant, string $publicId): ?object;

    public function forUpdate(int $tenant, string $publicId): ?object;

    public function attachFindings(object $run, int $page): void;

    public function lockTenant(int $tenant): void;

    public function byRequestKey(int $tenant, string $key): ?object;

    public function lastOrderId(int $tenant): int;

    public function startRun(int $tenant, string $id, string $key, array $limits): void;

    public function updateRun(int $tenant, int $runId, array $changes): void;

    public function nextAccount(int $tenant, int $cursor, int $last): ?int;

    public function recordFindings(int $tenant, int $run, array $keys): void;

    public function staleRuns(int $tenantId): iterable;

    public function markFailed(int $tenantId, string $runId): void;
}
