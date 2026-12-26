<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Auth;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Http\Controllers\ReportController as BaseReportController;
use Modules\Reports\App\Http\Requests\Admin\ReportRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends BaseReportController
{
    public function __construct()
    {
        $this->middleware(['auth:admin-api', 'permission:reports.show'])->only(['show']);
        $this->middleware(['auth:admin-api', 'permission:reports.export'])->only(['export', 'download']);
        $this->middleware('auth:admin-api')->only(['exportStatus']);
    }

    public function show(ReportRequest $request, ReportServiceInterface $service, string $type)
    {
        return $this->showReport($request, $service, $type, $request->tenantId(), null);
    }

    public function export(ReportRequest $request, ReportServiceInterface $service, string $type)
    {
        return $this->queueExport($request, $service, $type, $request->tenantId(), null, 'admin-api', (int) Auth::guard('admin-api')->id());
    }

    public function exportStatus(ReportServiceInterface $service, string $jobId)
    {
        return $this->status($service, $jobId, 'admin-api', (int) Auth::guard('admin-api')->id());
    }

    public function download(CohortReportServiceInterface $cohorts, ReportServiceInterface $service, string $jobId): BinaryFileResponse
    {
        return $this->exportDownload($cohorts, $service, $jobId, 'admin-api', (int) Auth::guard('admin-api')->id());
    }
}
