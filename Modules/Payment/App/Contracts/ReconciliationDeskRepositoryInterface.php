<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Payment\App\Reconciliation\ReconciliationEventType;

interface ReconciliationDeskRepositoryInterface
{
    public function deskPage(string $area, ?int $tenantId, array $filters): LengthAwarePaginator;

    public function byPublicId(string $area, ?int $tenantId, string $publicId): ReconciliationCase;

    public function lockByPublicId(string $area, int $tenantId, string $publicId): ReconciliationCase;

    public function lockTenant(int $tenantId): void;

    public function receipt(ReconciliationCase $case, string $key): ?object;

    public function timeline(ReconciliationCase $case): Collection;

    public function append(ReconciliationCase $case, ReconciliationEventType $type, string $reason, ?int $actorId = null,
        ?string $key = null, ?string $fingerprint = null, array $context = []): void;
}
