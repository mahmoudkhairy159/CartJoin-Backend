<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Http\Controllers\ReportController as BaseReportController;

class ReportController extends BaseReportController
{
    public function __construct()
    {
        $this->middleware(['auth:admin-api', 'permission:reports.show'])->only(['show']);
        $this->middleware(['auth:admin-api', 'permission:reports.export'])->only(['export']);
        $this->middleware('auth:admin-api')->only(['exportStatus']);
    }

    public function show(Request $request, ReportServiceInterface $service, string $type)
    {
        return $this->showReport($request, $service, $type, null, null, 'admin-api', (int) Auth::guard('admin-api')->id());
    }

    public function export(Request $request, ReportServiceInterface $service, string $type)
    {
        return $this->queueExport($request, $service, $type, null, null, 'admin-api', (int) Auth::guard('admin-api')->id());
    }

    public function exportStatus(ReportServiceInterface $service, string $jobId)
    {
        return $this->status($service, $jobId, 'admin-api', (int) Auth::guard('admin-api')->id());
    }
}
