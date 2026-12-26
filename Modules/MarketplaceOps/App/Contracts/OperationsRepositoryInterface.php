<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Models\PolicyAcceptance;
use Modules\MarketplaceOps\App\Models\ServiceCase;
use Modules\MarketplaceOps\App\Models\ServiceCaseEvent;
use Modules\MarketplaceOps\App\Models\ServicePolicy;

interface OperationsRepositoryInterface
{
    public function lockTenant(int $tenantId): void;

    public function relationship(int $tenantId, int $vendorId, bool $approvedOnly = false, bool $lock = false): object;

    public function assertActor(OperationsContext $context): void;

    public function policyByRequest(int $tenantId, string $key): ?ServicePolicy;

    public function latestPolicy(int $tenantId, ?string $asOf = null): ?ServicePolicy;

    public function findPolicy(int $tenantId, int $id): ServicePolicy;

    public function policies(int $tenantId): Collection;

    public function createPolicy(array $data): ServicePolicy;

    public function acceptance(int $tenantId, int $vendorId, int $policyId): ?PolicyAcceptance;

    public function createAcceptance(array $data): PolicyAcceptance;

    /** @return list<int> */
    public function missingPublicationEvidence(int $vendorId, array $requiredTypes, array $expiryTypes): array;

    public function reviewers(int $tenantId): Collection;

    public function participants(int $tenantId, string $search = '', int $perPage = 25): LengthAwarePaginator;

    public function caseByRequest(int $tenantId, int $vendorId, string $key): ?ServiceCase;

    public function listCases(OperationsContext $context, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findCase(OperationsContext $context, int $id): ServiceCase;

    public function caseEvents(OperationsContext $context, int $id, ?int $beforeId = null, int $perPage = 50): Collection;

    public function lockCase(OperationsContext $context, int $id): ServiceCase;

    public function createCase(array $data): ServiceCase;

    public function updateCase(ServiceCase $case, array $data): void;

    public function eventByRequest(ServiceCase $case, string $key): ?ServiceCaseEvent;

    public function appendEvent(array $data): ServiceCaseEvent;

    public function sourceOrder(int $tenantId, int $vendorId, int $id): object;

    public function sourceDocument(int $vendorId, int $id): object;

    public function lateDispatchTarget(int $tenantId, int $vendorId, int $orderId): bool;

    public function caseCounts(OperationsContext $context): array;

    public function requireCurrentPublicationEvidence(Builder $products): Builder;
}
