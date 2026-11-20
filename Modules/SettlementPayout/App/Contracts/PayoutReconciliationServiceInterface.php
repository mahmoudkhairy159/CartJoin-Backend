<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\SettlementPayout\App\Models\PayoutReconciliationImport;
use Modules\SettlementPayout\App\Models\PayoutReturnPosting;

interface PayoutReconciliationServiceInterface
{
    public function import(int $tenantId, int $actorId, array $statement): PayoutReconciliationImport;

    public function findImport(int $tenantId, int $id): PayoutReconciliationImport;

    public function listImports(int $tenantId, array $filters): LengthAwarePaginator;

    public function retryImport(int $tenantId, int $id): PayoutReconciliationImport;

    public function listEntries(int $tenantId, ?int $importId, array $filters): LengthAwarePaginator;

    public function listUnreconciledPayouts(int $tenantId, array $filters): LengthAwarePaginator;

    public function detail(int $tenantId, int $id): array;

    public function recheck(int $tenantId, int $id): array;

    public function acknowledge(int $tenantId, int $id, int $actorId, string $version, string $reason): array;

    public function postReturn(int $tenantId, int $id, int $actorId, string $version, string $reason): PayoutReturnPosting;

    public function process(int $tenantId, int $importId, int $dispatchVersion): void;

    public function markFailed(int $tenantId, int $importId, int $dispatchVersion): void;
}
