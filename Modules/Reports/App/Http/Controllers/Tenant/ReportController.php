<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Tenant;

use Illuminate\Support\Facades\Auth;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Http\Controllers\ReportController as BaseReportController;
use Modules\Reports\App\Http\Requests\Tenant\ReportRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends BaseReportController
{
    public function __construct()
    {
        $this->middleware(['auth:tenant-api', 'tenantPermission:reports.show'])->only(['show']);
        $this->middleware(['auth:tenant-api', 'tenantPermission:reports.export'])->only(['export', 'download']);
        $this->middleware('auth:tenant-api')->only(['exportStatus']);
    }

    public function show(ReportRequest $request, ReportServiceInterface $service, string $type)
    {
        return $this->showReport($request, $service, $type, $request->tenantId(), null);
    }

    public function export(ReportRequest $request, ReportServiceInterface $service, string $type)
    {
        return $this->queueExport($request, $service, $type, $request->tenantId(), null, 'tenant-api', (int) Auth::guard('tenant-api')->id());
    }

    public function exportStatus(ReportServiceInterface $service, string $jobId)
    {
        return $this->status($service, $jobId, 'tenant-api', (int) Auth::guard('tenant-api')->id());
    }

    public function download(CohortReportServiceInterface $cohorts, ReportServiceInterface $service, string $jobId): BinaryFileResponse
    {
        return $this->exportDownload($cohorts, $service, $jobId, 'tenant-api', (int) Auth::guard('tenant-api')->id());
    }
}
