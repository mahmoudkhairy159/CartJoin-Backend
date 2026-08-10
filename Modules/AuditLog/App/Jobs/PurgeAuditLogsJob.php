<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\AuditLog\App\Models\AuditLog;

final class PurgeAuditLogsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public readonly int $tenantId) {}

    public function handle(): void
    {
        $cutoff = now()->subYears((int) config('auditlog.retention_years', 2));
        $archiveEnabled = (bool) config('auditlog.archive.enabled', false);

        AuditLog::query()
            ->where('tenant_id', $this->tenantId)
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($archiveEnabled): void {
                if ($archiveEnabled) {
                    $path = trim((string) config('auditlog.archive.path', 'audit-logs'), '/')
                        .'/'.now()->format('Y/m/d/His').'-'.(string) $rows->first()->id.'.json';
                    Storage::disk((string) config('auditlog.archive.disk', 'local'))
                        ->put($path, $rows->toJson(JSON_PRETTY_PRINT));
                }

                AuditLog::query()
                    ->where('tenant_id', $this->tenantId)
                    ->whereIn('id', $rows->modelKeys())
                    ->delete();
            });
    }
}
