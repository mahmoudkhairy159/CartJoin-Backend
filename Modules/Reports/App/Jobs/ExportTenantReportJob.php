<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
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

    public function handle(ReportService $service): void
    {
        Cache::put(ReportService::cacheKey($this->jobId), ['status' => 'processing', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId], now()->addDay());
        $data = $service->read($this->type, $this->tenantId, $this->vendorId, $this->granularity, $this->start, $this->end);
        $path = "reports/{$this->jobId}.json";
        Storage::disk('local')->put($path, json_encode($data, JSON_THROW_ON_ERROR));
        Cache::put(ReportService::cacheKey($this->jobId), ['status' => 'ready', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId, 'download_url' => Storage::disk('local')->url($path), 'expires_at' => now()->addDay()->toIso8601String()], now()->addDay());
    }

    public function failed(\Throwable $exception): void
    {
        Cache::put(ReportService::cacheKey($this->jobId), ['status' => 'failed', 'actor_type' => $this->actorType, 'actor_id' => $this->actorId], now()->addDay());
        report($exception);
    }
}
