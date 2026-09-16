<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;

class GenerateReportsSnapshotsJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    private const REPORT_TYPES = ['revenue', 'orders', 'inventory', 'coupons', 'payments', 'shipping', 'products', 'users', 'refunds', 'profit'];

    public function __construct(public readonly int $tenantId) {}

    public function handle(ReportServiceInterface $service): void
    {
        $start = now()->subDay()->toDateString();
        $end = $start;

        foreach (self::REPORT_TYPES as $type) {
            try {
                $service->generateSnapshot($type, $this->tenantId, null, 'daily', $start, $end);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        // Vendor-scoped snapshots, one per approved (tenant, vendor) pair, so
        // vendor dashboards get the same daily granularity as the tenant-wide
        // surface instead of falling back to on-demand generation.
        $vendorIds = DB::table('tenant_vendors')
            ->where('tenant_id', $this->tenantId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->pluck('vendor_id');

        foreach ($vendorIds as $vendorId) {
            foreach (self::REPORT_TYPES as $type) {
                try {
                    $service->generateSnapshot($type, $this->tenantId, (int) $vendorId, 'daily', $start, $end);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }
    }
}
