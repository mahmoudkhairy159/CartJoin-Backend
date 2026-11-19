<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Http\Controllers\ReportController as BaseReportController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends BaseReportController
{
    public function __construct()
    {
        $this->middleware(['auth:vendor-api', 'vendorPermission:reports.show'])->only(['show']);
        $this->middleware(['auth:vendor-api', 'vendorPermission:reports.export'])->only(['export', 'download']);
        $this->middleware('auth:vendor-api')->only(['exportStatus']);
    }

    private function scope(Request $request): array
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $vendorId = (int) Auth::guard('vendor-api')->user()->vendor_id;
        abort_unless($tenantId > 0 && $vendorId > 0 && DB::table('tenant_vendors')->where(['tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'status' => 2])->exists(), 404);

        return [$tenantId, $vendorId];
    }

    public function show(Request $request, ReportServiceInterface $service, string $type)
    {
        [$tenantId, $vendorId] = $this->scope($request);

        return $this->showReport($request, $service, $type, $tenantId, $vendorId, 'vendor-api', (int) Auth::guard('vendor-api')->id());
    }

    public function export(Request $request, ReportServiceInterface $service, string $type)
    {
        [$tenantId, $vendorId] = $this->scope($request);

        return $this->queueExport($request, $service, $type, $tenantId, $vendorId, 'vendor-api', (int) Auth::guard('vendor-api')->id());
    }

    public function exportStatus(ReportServiceInterface $service, string $jobId)
    {
        return $this->status($service, $jobId, 'vendor-api', (int) Auth::guard('vendor-api')->id());
    }

    public function download(CohortReportServiceInterface $cohorts, ReportServiceInterface $service, string $jobId): BinaryFileResponse
    {
        return $this->exportDownload($cohorts, $service, $jobId, 'vendor-api', (int) Auth::guard('vendor-api')->id());
    }
}
