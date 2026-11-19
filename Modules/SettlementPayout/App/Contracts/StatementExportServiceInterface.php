<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Enums\StatementExportType;
use Modules\SettlementPayout\App\Models\StatementExport;

interface StatementExportServiceInterface
{
    public function request(StatementExportType $type, string $guard, int $actorId, array $filters): StatementExport;

    public function status(StatementExportType $type, string $guard, int $actorId, string $id): StatementExport;

    public function download(StatementExportType $type, string $guard, int $actorId, string $id): string;

    public function process(string $id): void;

    public function repair(): void;
}
