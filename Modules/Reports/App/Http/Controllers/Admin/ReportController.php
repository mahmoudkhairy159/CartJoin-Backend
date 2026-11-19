<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Admin;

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
        $this->middleware(['auth:admin-api', 'permission:reports.show'])->only(['show']);
        $this->middleware(['auth:admin-api', 'permission:reports.export'])->only(['export', 'download']);
        $this->middleware('auth:admin-api')->only(['exportStatus']);
    }

    public function show(Request $request, ReportServiceInterface $service, string $type)
    {
        return $this->showReport($request, $service, $type, $this->tenantScope($request), null, 'admin-api', (int) Auth::guard('admin-api')->id());
    }

    public function export(Request $request, ReportServiceInterface $service, string $type)
    {
        return $this->queueExport($request, $service, $type, $this->tenantScope($request), null, 'admin-api', (int) Auth::guard('admin-api')->id());
    }

    /**
     * Optional platform-admin `tenantId` filter. A plain query parameter on
     * this surface (never a resolved tenant context); absent means
     * platform-wide, present must name an existing tenant or the request is
     * rejected with 422, mirroring the inline period validation in the base.
     */
    private function tenantScope(Request $request): ?int
    {
        $raw = $request->query('tenantId');
        if ($raw === null || $raw === '') {
            return null;
        }

        abort_unless(is_numeric($raw) && (int) $raw > 0, 422);
        $tenantId = (int) $raw;
        abort_unless(DB::table('tenants')->where('id', $tenantId)->exists(), 422);

        return $tenantId;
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
