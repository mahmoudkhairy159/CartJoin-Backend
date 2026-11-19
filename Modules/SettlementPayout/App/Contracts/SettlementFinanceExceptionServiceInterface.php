<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReviewAction;
use Modules\SettlementPayout\App\Exceptions\SettlementSourceBlockedException;
use Modules\SettlementPayout\App\Models\SettlementFinanceException;

interface SettlementFinanceExceptionServiceInterface
{
    public function list(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function find(int $tenantId, int $id): SettlementFinanceException;

    public function review(int $tenantId, int $id, int $actorId, SettlementExceptionReviewAction $action, string $note): SettlementFinanceException;

    public function recordBlocked(SettlementGenerationData $data, SettlementSourceBlockedException $blocked): void;

    public function discoverSubsidyHolds(): void;
}
