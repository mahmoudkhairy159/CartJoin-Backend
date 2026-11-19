<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshRepositoryInterface;
use Modules\Reports\App\Contracts\ReportGeneratorInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Exceptions\ReportUnavailableException;
use Modules\Reports\App\Jobs\ExportReportJob;
use Modules\Reports\App\Jobs\ExportTenantReportJob;
use Modules\Reports\App\Models\CommerceReportSnapshot;
use Modules\Reports\App\Repositories\CommerceReportSnapshotRepository;

class ReportService implements ReportServiceInterface
{
    /** @param array<string, ReportGeneratorInterface> $generators */
    public function __construct(private readonly CommerceReportSnapshotRepository $snapshots, private readonly array $generators) {}

    public function generateSnapshot(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): CommerceReportSnapshot
    {
        $generator = $this->generator($type);
        $data = $generator->generate($tenantId, $vendorId, $start, $end);

        $metadata = [];
        if ($type === 'profit') {
            $metadata = ['definition_version' => 2];
        }
        if ($type === 'customer-cohorts') {
            $metadata = ['as_of' => $data['_as_of'], 'definition_version' => $data['_definition_version'], 'generated_at' => now()->utc()->toIso8601String()];
            unset($data['_as_of'], $data['_definition_version']);
        }

        return $this->snapshots->replace(['tenant_id' => $tenantId, 'report_type' => $this->storageType($type, $vendorId), 'period_granularity' => $granularity, 'period_start' => $start, 'period_end' => $end, 'data' => ['report_type' => $type, 'period_start' => $start, 'period_end' => $end, 'available' => true, 'data' => $data] + $metadata, 'generated_at' => now()]);
    }

    public function read(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): array
    {
        if (! isset($this->generators[$type])) {
            return ['report_type' => $type, 'available' => false, 'reason' => 'not_yet_available'];
        }
        $snapshot = $this->snapshots->exact($tenantId, $this->storageType($type, $vendorId), $granularity, $start, $end);
        if ($type === 'profit' && $snapshot !== null && ($snapshot->data['definition_version'] ?? null) !== 2) {
            return ['report_type' => $type, 'available' => false, 'reason' => 'definition_changed'];
        }

        return $snapshot?->data ?? ['report_type' => $type, 'available' => false, 'reason' => 'not_yet_available'];
    }

    public function export(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end, string $actorType, int $actorId): string
    {
        $jobId = (string) Str::uuid();
        Cache::put(self::cacheKey($jobId), ['status' => 'queued', 'actor_type' => $actorType, 'actor_id' => $actorId, 'report_type' => $type, 'definition_version' => null], now()->addDay());
        if ($tenantId === null) {
            ExportReportJob::dispatch($jobId, $type, $vendorId, $granularity, $start, $end, $actorType, $actorId)->onQueue('exports');
        } else {
            ExportTenantReportJob::dispatch($jobId, $type, $tenantId, $vendorId, $granularity, $start, $end, $actorType, $actorId)->onQueue('exports');
        }

        return $jobId;
    }

    public function exportStatus(string $jobId, string $actorType, int $actorId): array
    {
        $cohort = app(CohortReportServiceInterface::class)->exportStatus($jobId, $actorType, $actorId);
        if ($cohort !== null) {
            return $cohort;
        }
        $status = Cache::get(self::cacheKey($jobId));
        if (! is_array($status) || $status['actor_type'] !== $actorType || (int) $status['actor_id'] !== $actorId) {
            abort(404);
        }
        if (($status['status'] ?? null) === 'ready') {
            $profitVersion = ($status['report_type'] ?? null) === 'profit' ? ($status['definition_version'] ?? null)
                : (! isset($status['report_type']) ? app(ProfitSnapshotRefreshRepositoryInterface::class)->artifactProfitVersion($jobId) : false);
            if ((($status['report_type'] ?? null) === 'profit' || $profitVersion !== false) && $profitVersion !== 2) {
                return ['status' => 'failed', 'reason' => 'definition_changed', 'actor_type' => $actorType, 'actor_id' => $actorId];
            }
        }

        return $status;
    }

    private function generator(string $type): ReportGeneratorInterface
    {
        if (! isset($this->generators[$type])) {
            throw new ReportUnavailableException($type);
        }

        return $this->generators[$type];
    }

    private function storageType(string $type, ?int $vendorId): string
    {
        return $vendorId === null ? $type : "vendor_{$vendorId}_{$type}";
    }

    public static function cacheKey(string $jobId): string
    {
        return "reports:export:{$jobId}";
    }
}
