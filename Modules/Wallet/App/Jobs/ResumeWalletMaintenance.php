<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletAdjustmentRequestRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletExportRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletReviewRunRepositoryInterface;

final class ResumeWalletMaintenance implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public int $tenantId) {}

    public function handle(
        WalletAdjustmentRequestRepositoryInterface $adjustments,
        WalletReviewRunRepositoryInterface $runs,
        WalletExportRepositoryInterface $exports,
    ): void {
        $adjustments->expirePending($this->tenantId);
        foreach ($runs->staleRuns($this->tenantId) as $run) {
            ProcessWalletReviewRun::dispatch($this->tenantId, $run->public_id);
        }
        foreach ($exports->staleExports($this->tenantId) as $export) {
            GenerateWalletExportJob::dispatch($this->tenantId, $export->public_id);
        }
        foreach ($exports->expiredExports($this->tenantId) as $export) {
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
            $exports->expire($this->tenantId, (int) $export->id);
        }
    }
}
