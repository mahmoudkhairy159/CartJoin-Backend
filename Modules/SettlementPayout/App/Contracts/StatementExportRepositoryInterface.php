<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Enums\StatementExportStatus;
use Modules\SettlementPayout\App\Enums\StatementExportType;
use Modules\SettlementPayout\App\Models\StatementExport;

interface StatementExportRepositoryInterface
{
    public function createExport(array $attributes): StatementExport;

    public function forActor(string $id, StatementExportType $type, string $guard, int $actorId, ?int $tenantId, ?int $vendorId): ?StatementExport;

    public function claim(string $id): ?StatementExport;

    public function lock(StatementExport $lease): ?StatementExport;

    public function finish(StatementExport $lease, StatementExportStatus $status, ?string $reason = null): bool;

    /** @return iterable<StatementExport> */
    public function redispatchable(): iterable;

    /** @return iterable<StatementExport> */
    public function expired(): iterable;

    public function forget(StatementExport $row): void;
}
