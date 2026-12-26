<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Modules\Reports\App\Models\CohortReportExport;
use Modules\Reports\App\Models\CohortReportGeneration;
use Modules\Tenant\App\Models\Tenant;

interface CohortReportRepositoryInterface
{
    public function scopeKey(?int $tenantId, ?int $vendorId): string;

    public function generation(int $id, bool $lock = false): ?CohortReportGeneration;

    public function createGeneration(array $identity, array $attributes): CohortReportGeneration;

    public function latestGeneration(?int $tenant, ?int $vendor, string $from, string $to): ?CohortReportGeneration;

    public function exportByPublicId(string $id): ?CohortReportExport;

    public function exportById(int $id, bool $lock = false): ?CohortReportExport;

    public function createExport(array $attributes): CohortReportExport;

    public function tenant(int $id): Tenant;

    public function tenantExists(int $id): bool;

    public function vendorApproved(?int $tenant, ?int $vendor): bool;

    public function recoverWork(): array;

    public function failGeneration(CohortReportGeneration $row, string $error): void;

    public function failExport(CohortReportExport $row, string $error): void;

    public function lockPeriod(CohortReportGeneration $row): void;

    public function newerReady(CohortReportGeneration $row): bool;

    public function expiredFiles(): array;

    public function clearExpiredFile(int $id, string $path): void;

    public function acceptedFile(int $id, string $path): bool;

    public function generationForScope(?int $tenantId, ?int $vendorId, string $id): CohortReportGeneration;

    public function claimGeneration(int $id): ?CohortReportGeneration;

    public function claimExport(int $id): ?CohortReportExport;

    public function finishGeneration(CohortReportGeneration $lease): void;

    public function finishExport(CohortReportExport $lease, string $path): void;
}
