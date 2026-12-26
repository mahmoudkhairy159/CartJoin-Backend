<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\AuditLog\App\Models\AuditLog;
use RuntimeException;

final class PurgeAuditLogsJob implements RunsWithoutTenancy, ServicesExistingTenantObligations, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** An explicit null selects platform activity only. */
    public function __construct(public readonly ?int $tenantId) {}

    public function handle(): void
    {
        $cutoff = now()->subYears((int) config('auditlog.retention_years', 2));
        $archiveEnabled = (bool) config('auditlog.archive.enabled', false);
        $batches = 0;

        AuditLog::query()
            ->where('tenant_id', $this->tenantId)
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($archiveEnabled, &$batches): bool {
                if ($archiveEnabled) {
                    $path = trim((string) config('auditlog.archive.path', 'audit-logs'), '/')
                        .'/'.now()->format('Y/m/d/').(string) $rows->first()->id.'-'.(string) $rows->last()->id.'.json';
                    $disk = Storage::disk((string) config('auditlog.archive.disk', 'local'));
                    $contents = $rows->toJson(JSON_PRETTY_PRINT);
                    if (! $disk->put($path, $contents, ['visibility' => 'private']) || $disk->get($path) !== $contents) {
                        throw new RuntimeException('Audit archive could not be verified.');
                    }
                    $manifest = json_encode([
                        'sha256' => hash('sha256', $contents),
                        'rows' => $rows->count(),
                        'first_id' => $rows->first()->id,
                        'last_id' => $rows->last()->id,
                        'archive' => $path,
                    ], JSON_THROW_ON_ERROR);
                    if (! $disk->put($path.'.manifest', $manifest, ['visibility' => 'private'])
                        || $disk->get($path.'.manifest') !== $manifest) {
                        throw new RuntimeException('Audit archive manifest could not be verified.');
                    }
                }

                AuditLog::query()
                    ->where('tenant_id', $this->tenantId)
                    ->whereIn('id', $rows->modelKeys())
                    ->delete();

                return ++$batches < 10;
            });

        if ($batches >= 10) {
            self::dispatch($this->tenantId)->onQueue($this->queue ?? 'maintenance')->delay(now()->addSeconds(10));
        }
    }
}
