<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Vendor;

use Illuminate\Support\Facades\Auth;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Http\Controllers\ReportController as BaseReportController;
use Modules\Reports\App\Http\Requests\Vendor\ReportRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends BaseReportController
{
    public function __construct()
    {
        $this->middleware(['auth:vendor-api', 'vendorPermission:reports.show'])->only(['show']);
        $this->middleware(['auth:vendor-api', 'vendorPermission:reports.export'])->only(['export', 'download']);
        $this->middleware('auth:vendor-api')->only(['exportStatus']);
    }

    public function show(ReportRequest $request, ReportServiceInterface $service, string $type)
    {
        [$tenantId, $vendorId] = $request->workspace();

        return $this->showReport($request, $service, $type, $tenantId, $vendorId);
    }

    public function export(ReportRequest $request, ReportServiceInterface $service, string $type)
    {
        [$tenantId, $vendorId] = $request->workspace();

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
