<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Exceptions\ProfitDefinitionUnavailableException;
use Modules\Reports\App\Models\ReportExportFile;
use Modules\Reports\App\Services\ReportService;
use Modules\Reports\App\Support\ReportDefinitions;

final class ExportTenantReportJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    private ?ReportExportFile $claimedRun = null;

    private ?int $claimedAttempt = null;

    public function __construct(
        private readonly string $jobId,
        private readonly string $type,
        public readonly int $tenantId,
        private readonly ?int $vendorId,
        private readonly string $granularity,
        private readonly string $start,
        private readonly string $end,
        private readonly string $actorType,
        private readonly int $actorId,
    ) {}

    public function handle(ReportServiceInterface $service): void
    {
        $row = $service->findExportRun($this->jobId);
        if ($row !== null) {
            if (! $service->claimExportRun($row)) {
                return;
            }
            $this->claimedRun = $row->refresh();
            $this->claimedAttempt = (int) $this->claimedRun->attempts;
        }
        Cache::put(ReportService::cacheKey($this->jobId), ['status' => 'processing', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId, 'report_type' => $this->type, 'definition_version' => null], now()->addDay());
        // Durable failure is recorded here while this attempt's actual claim is
        // still known and fenced; Laravel resolves failed() from the original
        // queued payload, where no runtime claim state exists. Always rethrown.
        try {
            // Current identity, permission, tenant binding and vendor workspace
            // approval are re-checked at execution; any loss fails the run closed.
            if (! $service->exportExecutable($this->type, $this->tenantId, $this->vendorId, $this->actorType, $this->actorId)) {
                Cache::put(ReportService::cacheKey($this->jobId), ['status' => 'failed', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId, 'report_type' => $this->type, 'definition_version' => null, 'reason' => 'access_revoked'], now()->addDay());
                $service->revokeExportRun($this->claimedRun, $this->claimedAttempt ?? 0);

                return;
            }
            $versioned = ReportDefinitions::version($this->type, $this->vendorId) !== null;
            $data = ($this->type === 'coupons' || $versioned)
                ? $service->generateSnapshot($this->type, $this->tenantId, $this->vendorId, $this->granularity, $this->start, $this->end)->data
                : $service->readExportData($this->type, $this->tenantId, $this->vendorId, $this->granularity, $this->start, $this->end, $row?->export_filters ?? []);
            if ($this->type === 'profit' && ($data['available'] ?? false) !== true) {
                throw new ProfitDefinitionUnavailableException(($data['reason'] ?? null) === 'definition_changed' ? 'definition_changed' : 'not_generated');
            }
            $definition = ['report_type' => $this->type];
            if ($versioned) {
                $definition['definition_version'] = $data['definition_version'];
            }
            $definitionVersion = isset($definition['definition_version']) ? (int) $definition['definition_version'] : null;
            $expiresAt = $this->claimedRun?->expires_at ?? now()->addDay();
            if ($this->claimedRun !== null) {
                // Attempt-owned staging path: two executions never share one file,
                // so a stale attempt can only ever remove its own staging file.
                $stagingPath = "reports/{$this->jobId}-a{$this->claimedAttempt}.json.part";
                if (! Storage::disk('local')->put($stagingPath, $service->artifactContents($this->type, $data))) {
                    throw new \RuntimeException('Private report write failed.');
                }
                // Publishes under the current-claim lock (move, then ready).
                if (! $service->completeExportRun($this->claimedRun, (int) $this->claimedAttempt, $stagingPath, $definitionVersion)) {
                    return;
                }
            } else {
                $stagingPath = "reports/{$this->jobId}.json.part";
                if (! Storage::disk('local')->put($stagingPath, $service->artifactContents($this->type, $data))) {
                    throw new \RuntimeException('Private report write failed.');
                }
                if (! Storage::disk('local')->move($stagingPath, "reports/{$this->jobId}.json")) {
                    throw new \RuntimeException('Private report publication failed.');
                }
            }
            // The artifact is served through the authenticated, actor-bound download
            // endpoint; no unsigned storage URL is ever published. Readiness is only
            // advertised after the private file has actually been published.
            Cache::put(ReportService::cacheKey($this->jobId), ['status' => 'ready', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId, 'expires_at' => $expiresAt->toIso8601String()] + $definition, now()->addDay());
        } catch (\Throwable $exception) {
            try {
                $service->failExportRun($this->jobId, $exception, $this->claimedAttempt);
            } catch (\Throwable) {
                // The framework failed() path below stays authoritative when the durable row is unreachable.
            }
            throw $exception;
        }
    }

    public function failed(\Throwable $exception): void
    {
        $status = ['status' => 'failed', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId, 'report_type' => $this->type, 'definition_version' => null];
        if ($exception instanceof ProfitDefinitionUnavailableException) {
            $status['reason'] = $exception->reason;
        }
        Cache::put(ReportService::cacheKey($this->jobId), $status, now()->addDay());
        // A fresh payload has no runtime claim state: the durable failure was
        // already recorded inside handle() under the fenced claim. Recording
        // again here is skipped, so this callback can never demote a newer attempt.
        try {
            app(ReportServiceInterface::class)->failExportRun($this->jobId, $exception, $this->claimedAttempt);
        } catch (\Throwable) {
        }
        report($exception);
    }
}
