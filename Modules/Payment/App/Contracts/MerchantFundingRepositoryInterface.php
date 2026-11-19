<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Carbon\CarbonImmutable;

interface MerchantFundingRepositoryInterface
{
    public function available(): bool;

    public function rolloutAt(): ?string;

    public function retain(array $observation, array $orderIds, array $settledIds): void;

    public function receiptRows(int $tenantId, array $orderIds, CarbonImmutable $asOf): array;

    public function observationPage(int $tenantId, array $orderIds, CarbonImmutable $asOf, int $after): array;
}
