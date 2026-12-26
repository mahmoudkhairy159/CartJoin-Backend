<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\SettlementPayout\App\Models\PayoutEvent;

interface PayoutEventRepositoryInterface
{
    public function record(array $attributes): void;

    public function findByIdempotencyKey(string $key): ?PayoutEvent;

    public function history(int $tenantId, int $payoutId, int $perPage): LengthAwarePaginator;
}
