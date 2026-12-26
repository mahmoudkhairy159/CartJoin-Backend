<?php

declare(strict_types=1);

namespace Modules\Commission\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Commission\App\Contracts\CommissionLedgerRepositoryInterface;
use Modules\Commission\App\Contracts\CommissionLedgerServiceInterface;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionLedgerScope;
use Modules\Commission\App\Models\OrderItemCommission;

final readonly class CommissionLedgerService implements CommissionLedgerServiceInterface
{
    public function __construct(
        private CommissionLedgerRepositoryInterface $repository,
        private CommissionServiceInterface $commissions,
    ) {}

    public function commissions(CommissionLedgerScope $scope, array $filters): LengthAwarePaginator
    {
        $page = $this->repository->commissions($scope, $filters);
        if ($scope->vendorId !== null) {
            $summaries = $this->commissions->feeSummaries($page->getCollection());
            foreach ($page as $entry) {
                $entry->setAttribute('fee_summary', $summaries[$entry->id]);
            }
        }

        return $page;
    }

    public function find(CommissionLedgerScope $scope, int $id): ?OrderItemCommission
    {
        $entry = $this->repository->find($scope, $id);
        if ($entry && $scope->vendorId !== null) {
            $entry->setAttribute('fee_summary', $this->commissions->feeSummary($entry));
        }

        return $entry;
    }

    public function adjustments(CommissionLedgerScope $scope, array $filters): LengthAwarePaginator
    {
        return $this->repository->adjustments($scope, $filters);
    }

    public function dropdown(array $filters): LengthAwarePaginator
    {
        return $this->repository->dropdown($filters);
    }
}
