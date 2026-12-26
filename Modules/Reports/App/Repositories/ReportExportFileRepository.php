<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Reports\App\Contracts\ReportExportFileRepositoryInterface;
use Modules\Reports\App\DTOs\ExportOperationScope;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Models\ReportExportFile;
use Modules\Reports\App\Support\ReportDefinitions;

final class ReportExportFileRepository extends CustomBaseRepository implements ReportExportFileRepositoryInterface
{
    public function model(): string
    {
        return ReportExportFile::class;
    }

    private function operationHistory(ExportOperationScope $scope): Builder
    {
        return $this->model->newQuery()
            ->where('actor_type', $scope->actorType)->where('actor_id', $scope->actorId)
            ->when($scope->tenantId !== null, fn ($query) => $query->where('tenant_id', $scope->tenantId))
            ->when($scope->vendorId !== null, fn ($query) => $query->where('vendor_id', $scope->vendorId))
            ->when($scope->tenantId !== null && $scope->vendorId === null, fn ($query) => $query->whereNull('vendor_id'))
            ->when(! $scope->canReadSearch, fn ($query) => $query->where('report_type', '!=', 'search-analytics'))
            ->when(! $scope->canReadAudit, fn ($query) => $query->where('report_type', '!=', 'audit-log'));
    }

    public function byPublicIdForActor(string $publicId, int $actorType, int $actorId, ?int $tenantId, ?int $vendorId): ?ReportExportFile
    {
        return ReportExportFile::query()
            ->where('public_id', $publicId)
            ->where('actor_type', $actorType)
            ->where('actor_id', $actorId)
            // Independent original-scope predicates: a scoped guard only ever
            // matches rows captured for its own resolved context; central
            // admin passes null/null and is bound by the stored scope instead.
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->when($tenantId !== null && $vendorId === null, fn ($q) => $q->whereNull('vendor_id'))
            ->first();
    }

    public function byPublicIdForWork(string $publicId): ?ReportExportFile
    {
        return ReportExportFile::query()->where('public_id', $publicId)->first();
    }

    public function createExport(array $attributes): ReportExportFile
    {
        $export = ReportExportFile::create($attributes);
        if (! $export->exists) {
            throw new \RuntimeException('Report export creation rejected.');
        }

        return $export;
    }

    public function claim(ReportExportFile $row): bool
    {
        // CAS on the original attempt counter plus a monotonic increment: a
        // stale pre-recovery row can neither reuse nor reset an attempt number.
        return ReportExportFile::query()
            ->where('id', $row->id)
            ->where('status', CohortWorkStatus::QUEUED->value)
            ->where('attempts', $row->attempts)
            ->where('expires_at', '>', now())
            ->update(['status' => CohortWorkStatus::PROCESSING->value, 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]) === 1;
    }

    public function leaseForPublication(string $publicId): ?ReportExportFile
    {
        return ReportExportFile::query()->where('public_id', $publicId)->lockForUpdate()->first();
    }

    public function markReady(string $publicId, int $attempt, string $path, ?int $definitionVersion): bool
    {
        return ReportExportFile::query()
            ->where('public_id', $publicId)
            ->where('status', CohortWorkStatus::PROCESSING->value)
            ->where('attempts', $attempt)
            ->where('expires_at', '>', now())
            ->update(['status' => CohortWorkStatus::READY->value, 'path' => $path, 'definition_version' => $definitionVersion, 'failure_reason' => null, 'error_class' => null, 'updated_at' => now()]) === 1;
    }

    public function markFailed(string $publicId, int $attempt, string $errorClass, ?string $failureReason): bool
    {
        return ReportExportFile::query()
            ->where('public_id', $publicId)
            ->where('status', CohortWorkStatus::PROCESSING->value)
            ->where('attempts', $attempt)
            ->update(['status' => CohortWorkStatus::FAILED->value, 'error_class' => $errorClass, 'failure_reason' => $failureReason, 'updated_at' => now()]) === 1;
    }

    public function failStaleProcessing(int $olderThanMinutes): void
    {
        ReportExportFile::query()->where('status', CohortWorkStatus::PROCESSING->value)
            ->whereNotNull('cancel_requested_at')->where('updated_at', '<', now()->subMinutes($olderThanMinutes))
            ->update(['status' => CohortWorkStatus::FAILED->value, 'failure_reason' => 'cancelled', 'updated_at' => now()]);

        // Bulk maintenance: only PROCESSING rows are touched, so a published
        // result can never be demoted by a stale lease sweep.
        ReportExportFile::query()
            ->where('status', CohortWorkStatus::PROCESSING->value)
            ->whereNull('cancel_requested_at')
            ->where('updated_at', '<', now()->subMinutes($olderThanMinutes))
            ->update(['status' => CohortWorkStatus::FAILED->value, 'error_class' => 'stale_execution_lease', 'failure_reason' => 'execution_stalled', 'updated_at' => now()]);
    }

    public function expiredFiles(int $limit = 100): array
    {
        return ReportExportFile::query()
            ->where('expires_at', '<=', now())
            ->whereNull('cleaned_at')
            ->orderBy('id')->limit($limit)->get()->all();
    }

    public function markCleaned(int $id): void
    {
        ReportExportFile::query()
            ->where('id', $id)
            ->where('expires_at', '<=', now())
            ->whereNull('cleaned_at')
            ->update(['cleaned_at' => now(), 'path' => null, 'updated_at' => now()]);
    }

    public function lostQueued(int $olderThanMinutes): array
    {
        return ReportExportFile::query()
            ->where('status', CohortWorkStatus::QUEUED->value)
            ->where('available_at', '<=', now())
            ->where('expires_at', '>', now())
            ->where('updated_at', '<', now()->subMinutes($olderThanMinutes))
            ->orderBy('id')->limit(100)->get()->all();
    }

    public function operations(ExportOperationScope $scope, ?string $status): CursorPaginator
    {
        $query = $this->operationHistory($scope);
        if ($status === 'cancelled') {
            $query->where('failure_reason', 'cancelled');
        } elseif ($status === 'cancelling') {
            $query->where('status', CohortWorkStatus::PROCESSING->value)->whereNotNull('cancel_requested_at')
                ->where('expires_at', '>', now());
        } elseif ($status === 'expired') {
            $query->where('expires_at', '<=', now())->where(fn ($filter) => $filter->whereNull('failure_reason')->orWhere('failure_reason', '!=', 'cancelled'));
        } elseif ($status !== null) {
            $this->filterStatus($query, CohortWorkStatus::fromWire($status));
            $query->where('expires_at', '>', now())->whereNull('cancel_requested_at')
                ->where(fn ($filter) => $filter->whereNull('failure_reason')->orWhere('failure_reason', '!=', 'cancelled'));
        }

        // Derive cursors from the numeric sort key before replacing it with the public UUID.
        return $query->orderByDesc('id')->cursorPaginate(25);
    }

    /** Older definitions cannot be downloaded. Filter them before computing the cursor. */
    private function filterStatus(Builder $query, CohortWorkStatus $status): void
    {
        if (! in_array($status, [CohortWorkStatus::READY, CohortWorkStatus::FAILED], true)) {
            $query->where('status', $status->value);

            return;
        }

        $obsolete = static function (Builder $rows): void {
            $rows->where(fn (Builder $profit) => $profit->where('report_type', 'profit')
                ->whereRaw('COALESCE(definition_version, 0) <> ?', [ReportDefinitions::PROFIT]))
                ->orWhere(fn (Builder $seller) => $seller->where('report_type', 'revenue')->whereNotNull('vendor_id')
                    ->whereRaw('COALESCE(definition_version, 0) <> ?', [ReportDefinitions::VENDOR_REVENUE]));
        };

        if ($status === CohortWorkStatus::READY) {
            $query->where('status', $status->value)->whereNot($obsolete);

            return;
        }

        $query->where(fn (Builder $failed) => $failed->where('status', $status->value)
            ->orWhere(fn (Builder $stale) => $stale->where('status', CohortWorkStatus::READY->value)->where($obsolete)));
    }

    public function operation(ExportOperationScope $scope, string $id, bool $lock = false): ReportExportFile
    {
        return $this->operationHistory($scope)->where('public_id', $id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function retryFor(ExportOperationScope $scope, string $id): ?ReportExportFile
    {
        return $this->operationHistory($scope)->where('retry_of', $id)->first();
    }

    public function cancel(ReportExportFile $row): void
    {
        $changes = $row->status === CohortWorkStatus::QUEUED->value
            ? ['status' => CohortWorkStatus::FAILED->value, 'failure_reason' => 'cancelled']
            : ['cancel_requested_at' => now()];
        if (! $row->update($changes)) {
            throw new \RuntimeException('Report export cancellation rejected.');
        }
    }

    public function auditRows(Builder $authorizedRows, string $start, string $end): Collection
    {
        return $authorizedRows->without(['causer', 'subject'])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', CarbonImmutable::parse($end, 'UTC')->addDay())
            ->limit(AuditLogServiceInterface::EXPORT_LIMIT + 1)->get();
    }
}
