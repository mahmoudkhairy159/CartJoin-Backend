<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Commission\App\DTOs\CommissionLedgerScope;
use Modules\Commission\App\Models\OrderItemCommission;

interface CommissionLedgerRepositoryInterface
{
    public function commissions(CommissionLedgerScope $scope, array $filters): LengthAwarePaginator;

    public function adjustments(CommissionLedgerScope $scope, array $filters): LengthAwarePaginator;

    public function find(CommissionLedgerScope $scope, int $id): ?OrderItemCommission;

    public function dropdown(array $filters): LengthAwarePaginator;
}
