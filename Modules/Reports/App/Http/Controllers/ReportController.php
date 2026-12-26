<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Http\Requests\ReportPeriodRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

abstract class ReportController extends Controller
{
    use ApiResponseTrait;

    protected function showReport(ReportPeriodRequest $request, ReportServiceInterface $service, string $type, ?int $tenantId, ?int $vendorId): JsonResponse
    {
        [$granularity, $start, $end] = $request->period();

        return $this->successResponse($service->read($type, $tenantId, $vendorId, $granularity, $start, $end));
    }

    protected function queueExport(ReportPeriodRequest $request, ReportServiceInterface $service, string $type, ?int $tenantId, ?int $vendorId, string $actorType, int $actorId): JsonResponse
    {
        [$granularity, $start, $end] = $request->period();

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
}
