<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Models\SettlementGenerationRun;

interface SettlementGenerationRunRepositoryInterface
{
    public function forWindow(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): ?SettlementGenerationRun;

    public function forTenant(int $tenantId, int $id): SettlementGenerationRun;

    public function createRun(array $attributes): SettlementGenerationRun;

    public function updateRun(SettlementGenerationRun $run, array $changes): void;
}
