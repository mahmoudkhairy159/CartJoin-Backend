<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Modules\Reports\App\DTOs\ReportExportDownload;
use Modules\Reports\App\Models\CommerceReportSnapshot;
use Modules\Reports\App\Models\ReportExportFile;

interface ReportServiceInterface
{
    public function generateSnapshot(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): CommerceReportSnapshot;

    public function read(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): array;

    public function export(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end, string $actorType, int $actorId): string;

    public function exportStatus(string $jobId, string $actorType, int $actorId): array;

    /** Resolves the actor-bound private artifact for the shared download route; 404 otherwise. */
    public function download(string $jobId, string $actorType, int $actorId): ReportExportDownload;

    public function findExportRun(string $jobId): ?ReportExportFile;

    public function claimExportRun(ReportExportFile $row): bool;

    /** Execution-time re-check of identity, permission and captured scope; false fails the run closed. */
    public function exportExecutable(string $type, ?int $tenantId, ?int $vendorId, string $actorType, int $actorId): bool;

    /**
     * Attempt-fenced atomic publication under a current-claim row lock: the
     * verified current unexpired attempt moves its attempt-owned staging file
     * into place, and only then becomes ready. Failed I/O never advertises
     * readiness; returns false when a newer attempt or expiry superseded this one.
     */
    public function completeExportRun(ReportExportFile $row, int $attempt, string $tempPath, ?int $definitionVersion): bool;

    public function revokeExportRun(?ReportExportFile $row, int $attempt): void;

    /** Attempt-fenced durable failure; null attempt leaves the durable row untouched. */
    public function failExportRun(string $jobId, \Throwable $exception, ?int $attempt): void;

    /** Expired artifact deletion plus stale/lost durable run recovery, run by scheduled maintenance. */
    public function repairExports(): void;
}
