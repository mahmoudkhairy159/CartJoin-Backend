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
use Modules\Reports\App\Services\ReportService;

final class ExportTenantReportJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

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
        Cache::put(ReportService::cacheKey($this->jobId), ['status' => 'processing', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId, 'report_type' => $this->type, 'definition_version' => null], now()->addDay());
        $data = $service->read($this->type, $this->tenantId, $this->vendorId, $this->granularity, $this->start, $this->end);
        if ($this->type === 'profit' && ($data['available'] ?? false) !== true) {
            throw new ProfitDefinitionUnavailableException(($data['reason'] ?? null) === 'definition_changed' ? 'definition_changed' : 'not_generated');
        }
        $definition = ['report_type' => $this->type];
        if ($this->type === 'profit') {
            $definition['definition_version'] = $data['definition_version'];
        }
        $path = "reports/{$this->jobId}.json";
        Storage::disk('local')->put($path, json_encode($data, JSON_THROW_ON_ERROR));
        Cache::put(ReportService::cacheKey($this->jobId), ['status' => 'ready', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId, 'download_url' => Storage::disk('local')->url($path), 'expires_at' => now()->addDay()->toIso8601String()] + $definition, now()->addDay());
    }

    public function failed(\Throwable $exception): void
    {
        $status = ['status' => 'failed', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId, 'report_type' => $this->type, 'definition_version' => null];
        if ($exception instanceof ProfitDefinitionUnavailableException) {
            $status['reason'] = $exception->reason;
        }
        Cache::put(ReportService::cacheKey($this->jobId), $status, now()->addDay());
        report($exception);
    }
}
