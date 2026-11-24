<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Reports\App\Contracts\ReportExportFileRepositoryInterface;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Models\ReportExportFile;

final class ReportExportFileRepository extends CustomBaseRepository implements ReportExportFileRepositoryInterface
{
    public function model(): string
    {
        return ReportExportFile::class;
    }

    public function operationHistory(int $actorType, int $actorId, ?int $tenantId, ?int $vendorId): \Illuminate\Database\Eloquent\Builder
    {
        return $this->model->newQuery()
            ->where('actor_type', $actorType)
            ->where('actor_id', $actorId)
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->when($vendorId !== null, fn ($query) => $query->where('vendor_id', $vendorId))
            ->when($tenantId !== null && $vendorId === null, fn ($query) => $query->whereNull('vendor_id'));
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
        return ReportExportFile::create($attributes);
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
}
