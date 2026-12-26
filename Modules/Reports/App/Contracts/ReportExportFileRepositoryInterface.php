<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Reports\App\DTOs\ExportOperationScope;
use Modules\Reports\App\Models\ReportExportFile;

interface ReportExportFileRepositoryInterface
{
    /**
     * Request read: independently bound to the public id, the enqueuing actor
     * and the original tenant/vendor scope. Scoped guards pass their resolved
     * context ids; central admin passes null/null (stored-scope resolvability
     * is validated separately against the owning-module ports).
     */
    public function byPublicIdForActor(string $publicId, int $actorType, int $actorId, ?int $tenantId, ?int $vendorId): ?ReportExportFile;

    /** Explicit worker/cleanup lookup without actor or scope predicates. */
    public function byPublicIdForWork(string $publicId): ?ReportExportFile;

    public function createExport(array $attributes): ReportExportFile;

    /** Atomically claims a queued, unexpired durable run (CAS on the original attempt counter). */
    public function claim(ReportExportFile $row): bool;

    /** Current row locked for the remainder of the enclosing publication transaction. */
    public function leaseForPublication(string $publicId): ?ReportExportFile;

    /** Attempt-fenced publication: only the current claimed, unexpired attempt can publish. */
    public function markReady(string $publicId, int $attempt, string $path, ?int $definitionVersion): bool;

    /** Attempt-fenced failure: never overwrites a newer published result. */
    public function markFailed(string $publicId, int $attempt, string $errorClass, ?string $failureReason): bool;

    /** Single-attempt exports whose execution lease stalled are failed, not retried. */
    public function failStaleProcessing(int $olderThanMinutes): void;

    /** Expired records whose cleanup cursor has not advanced yet, oldest first. */
    public function expiredFiles(int $limit = 100): array;

    /** Advances the cleanup cursor once this record's pinned artifacts are handled. */
    public function markCleaned(int $id): void;

    /** @return array<int, ReportExportFile> queued rows whose broker dispatch was likely lost */
    public function lostQueued(int $olderThanMinutes): array;

    public function operations(ExportOperationScope $scope, ?string $status): CursorPaginator;

    public function operation(ExportOperationScope $scope, string $id, bool $lock = false): ReportExportFile;

    public function retryFor(ExportOperationScope $scope, string $id): ?ReportExportFile;

    public function cancel(ReportExportFile $row): void;

    public function auditRows(Builder $authorizedRows, string $start, string $end): Collection;
}
