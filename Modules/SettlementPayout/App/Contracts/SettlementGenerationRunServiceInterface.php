<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Models\SettlementGenerationRun;

interface SettlementGenerationRunServiceInterface
{
    public function queue(int $tenantId, int $actorId, int $vendorId, int $currencyId, string $from, string $to): SettlementGenerationRun;

    public function show(int $tenantId, int $id): SettlementGenerationRun;

    public function run(int $tenantId, int $id, int $revision): void;

    public function markFailed(int $tenantId, int $id, int $revision): void;
}
