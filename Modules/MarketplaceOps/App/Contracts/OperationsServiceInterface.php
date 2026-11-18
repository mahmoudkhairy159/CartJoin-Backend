<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Models\PolicyAcceptance;
use Modules\MarketplaceOps\App\Models\ServiceCase;
use Modules\MarketplaceOps\App\Models\ServicePolicy;

interface OperationsServiceInterface
{
    public function policies(OperationsContext $context): Collection;

    public function currentPolicy(OperationsContext $context): array;

    public function publishPolicy(OperationsContext $context, array $input): ServicePolicy;

    public function acceptPolicy(OperationsContext $context, int $policyId, string $policyHash): PolicyAcceptance;

    public function reviewers(OperationsContext $context, ?int $caseId = null): Collection;

    public function participants(OperationsContext $context, string $search = '', int $perPage = 25): LengthAwarePaginator;

    public function listCases(OperationsContext $context, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function showCase(OperationsContext $context, int $id): ServiceCase;

    public function caseEvents(OperationsContext $context, int $id, ?int $beforeId = null, int $perPage = 50): Collection;

    public function openCase(OperationsContext $context, array $input): ServiceCase;

    public function respond(OperationsContext $context, int $id, array $input): ServiceCase;

    public function review(OperationsContext $context, int $id, array $input): ServiceCase;

    public function assign(OperationsContext $context, int $id, array $input): ServiceCase;

    public function summary(OperationsContext $context): array;

    public function queue(OperationsContext $context, string $key, int $perPage = 15): LengthAwarePaginator;
}
