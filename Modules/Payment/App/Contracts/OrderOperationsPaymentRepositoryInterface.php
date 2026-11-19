<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

interface OrderOperationsPaymentRepositoryInterface
{
    public function rolloutAt(): ?string;

    public function append(array $row): void;

    public function observations(int $tenantId, array $orderIds, array $invoiceIds, CarbonImmutable $asOf): Collection;
}
