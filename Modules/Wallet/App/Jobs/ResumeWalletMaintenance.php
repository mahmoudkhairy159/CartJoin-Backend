<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ResumeWalletMaintenance implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public int $tenantId) {}

    public function handle(): void
    {
        DB::table('wallet_adjustment_requests')->where('tenant_id', $this->tenantId)->where('status', 1)
            ->where('expires_at', '<=', now())->update(['status' => 5, 'decided_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('wallet_reconciliation_runs')->where('tenant_id', $this->tenantId)->whereIn('status', [1, 2])
            ->where('updated_at', '<', now()->subMinutes(10))->lazyById(100) as $run) {
            ProcessWalletReviewRun::dispatch($this->tenantId, $run->public_id);
        }
        $exports = DB::table('wallet_exports')->where('tenant_id', $this->tenantId);
        foreach ((clone $exports)->where('expires_at', '>', now())->whereIn('status', [1, 2])
            ->where('updated_at', '<', now()->subMinutes(15))->lazyById(100) as $export) {
            GenerateWalletExportJob::dispatch($this->tenantId, $export->public_id);
        }
        foreach ((clone $exports)->where('expires_at', '<=', now())->where('status', '<>', 5)->lazyById(100) as $export) {
            if ($export->file_path && str_starts_with($export->file_path, "wallet-exports/{$this->tenantId}/")) {
                if (! Storage::disk($export->storage_disk)->delete($export->file_path)) {
                    continue;
                }
            }
            if ($export->storage_disk && Str::isUuid((string) $export->public_id)) {
                $disk = Storage::disk($export->storage_disk);
                $directory = "wallet-exports/{$this->tenantId}/{$export->public_id}";
                if ($disk->directoryExists($directory) && ! $disk->deleteDirectory($directory)) {
                    continue;
                }
            }
            (clone $exports)->where('id', $export->id)->update(['status' => 5, 'lease_token' => null, 'updated_at' => now()]);
        }
    }
}
