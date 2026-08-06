<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Modules\Reports\App\Models\CommerceReportSnapshot;

interface ReportServiceInterface
{
    public function generateSnapshot(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): CommerceReportSnapshot;

    public function read(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): array;

    public function export(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end, string $actorType, int $actorId): string;

    public function exportStatus(string $jobId, string $actorType, int $actorId): array;
}
