<?php

declare(strict_types=1);

namespace Modules\Admin\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Admin\App\Enums\AdminExportJobStatus;
use Modules\Admin\App\Enums\AdminExportJobType;
use Modules\Admin\App\Jobs\GenerateAdminsExportJob;
use Modules\Admin\App\Models\AdminExportJob;
use Modules\Tenant\App\Enums\TenantExportJobStatus;
use Modules\Tenant\App\Enums\TenantExportJobType;
use Modules\Tenant\App\Models\TenantExportJob;
use Modules\Tenant\App\Jobs\GenerateTenantsExportJob;
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Enums\TenantBranchExportJobType;
use Modules\Tenant\App\Models\TenantBranchExportJob;
use Modules\Tenant\App\Jobs\GenerateTenantBranchesExportJob;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Enums\UserExportJobType;
use Modules\User\App\Models\UserExportJob;
use Modules\User\App\Jobs\GenerateUsersExportJob;
use Modules\Vendor\App\Enums\VendorExportJobStatus;
use Modules\Vendor\App\Enums\VendorExportJobType;
use Modules\Vendor\App\Models\VendorExportJob;
use Modules\Vendor\App\Jobs\GenerateVendorsExportJob;
use Throwable;

final class ReconcileAdminExportsCommand extends Command
{
    protected $signature = 'admin:reconcile-export-jobs';

    protected $description = 'Recover queued and abandoned spreadsheet exports';

    public function handle(): int
    {
        foreach ([
            [AdminExportJob::class, AdminExportJobType::EXPORT, AdminExportJobStatus::QUEUED, AdminExportJobStatus::PROCESSING, AdminExportJobStatus::FAILED, GenerateAdminsExportJob::class],
            [TenantExportJob::class, TenantExportJobType::EXPORT, TenantExportJobStatus::QUEUED, TenantExportJobStatus::PROCESSING, TenantExportJobStatus::FAILED, GenerateTenantsExportJob::class],
            [TenantBranchExportJob::class, TenantBranchExportJobType::EXPORT, TenantBranchExportJobStatus::QUEUED, TenantBranchExportJobStatus::PROCESSING, TenantBranchExportJobStatus::FAILED, GenerateTenantBranchesExportJob::class],
            [UserExportJob::class, UserExportJobType::EXPORT, UserExportJobStatus::QUEUED, UserExportJobStatus::PROCESSING, UserExportJobStatus::FAILED, GenerateUsersExportJob::class],
            [VendorExportJob::class, VendorExportJobType::EXPORT, VendorExportJobStatus::QUEUED, VendorExportJobStatus::PROCESSING, VendorExportJobStatus::FAILED, GenerateVendorsExportJob::class],
        ] as [$model, $type, $queued, $processing, $failed, $job]) {
            $this->reconcile($model, $type, $queued, $processing, $failed, $job);
        }

        return self::SUCCESS;
    }

    private function reconcile(string $model, \BackedEnum $type, \BackedEnum $queued, \BackedEnum $processing, \BackedEnum $failed, string $job): void
    {
        $stale = now()->subMinutes(30);
        $expired = now()->subDay();
        $rows = $model::query()
            ->where('type', $type->value)
            ->whereIn('status', [$queued->value, $processing->value])
            ->where('updated_at', '<=', $stale)
            ->orderBy('updated_at')->orderBy('id')->limit(100)->get();

        foreach ($rows as $row) {
            $expiredRun = $row->requested_at <= $expired;
            $claimed = $model::query()->whereKey($row->id)
                ->where('status', $row->status->value)
                ->where('updated_at', '<=', $stale)
                ->update($expiredRun
                    ? ['status' => $failed->value, 'failure_code' => 'recovery_window_elapsed']
                    : ['status' => $queued->value, 'started_at' => null]);
            if ($claimed !== 1 || $expiredRun) {
                continue;
            }

            try {
                $job::dispatch($row->public_id);
            } catch (Throwable $e) {
                Log::warning('Spreadsheet export recovery could not enqueue work.', [
                    'public_id' => $row->public_id,
                    'exception_type' => $e::class,
                ]);
            }
        }
    }
}
