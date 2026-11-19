<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

abstract class ReportController extends Controller
{
    use ApiResponseTrait;

    protected function showReport(Request $request, ReportServiceInterface $service, string $type, ?int $tenantId, ?int $vendorId, string $actorType, int $actorId): JsonResponse
    {
        [$granularity, $start, $end] = $this->period($request);

        return $this->successResponse($service->read($type, $tenantId, $vendorId, $granularity, $start, $end));
    }

    protected function queueExport(Request $request, ReportServiceInterface $service, string $type, ?int $tenantId, ?int $vendorId, string $actorType, int $actorId): JsonResponse
    {
        [$granularity, $start, $end] = $this->period($request);

        return $this->successResponse(['job_id' => $service->export($type, $tenantId, $vendorId, $granularity, $start, $end, $actorType, $actorId)]);
    }

    protected function status(ReportServiceInterface $service, string $jobId, string $actorType, int $actorId): JsonResponse
    {
        return $this->successResponse($service->exportStatus($jobId, $actorType, $actorId));
    }

    /**
     * The shared `reports/exports/{jobId}/download` route serves cohort exports
     * through their existing dedicated contract first; any other job id falls
     * through to the actor-bound generic export download. Both stream a private
     * JSON attachment — no unsigned storage URL is ever returned.
     */
    protected function exportDownload(CohortReportServiceInterface $cohorts, ReportServiceInterface $service, string $jobId, string $actorType, int $actorId): BinaryFileResponse
    {
        $cohortPath = $cohorts->downloadOrNull($jobId, $actorType, $actorId);
        if ($cohortPath !== null) {
            return response()->download($cohortPath, 'customer-cohorts.json', ['Cache-Control' => 'private, no-store'])->setPrivate();
        }
        $download = $service->download($jobId, $actorType, $actorId);

        return response()->download($download->path, $download->filename, ['Cache-Control' => 'private, no-store'])->setPrivate();
    }

    private function period(Request $request): array
    {
        $granularity = (string) $request->input('period', 'daily');
        abort_unless(in_array($granularity, ['daily', 'weekly', 'monthly'], true), 422);
        $start = (string) $request->input('from', now('UTC')->toDateString());
        $end = (string) $request->input('to', $start);
        abort_unless($this->isDate($start) && $this->isDate($end) && $start <= $end, 422);

        return [$granularity, $start, $end];
    }

    private function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
