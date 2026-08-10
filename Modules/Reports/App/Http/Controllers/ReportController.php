<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Reports\App\Contracts\ReportServiceInterface;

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

    private function period(Request $request): array
    {
        $granularity = (string) $request->input('period', 'daily');
        abort_unless(in_array($granularity, ['daily', 'weekly', 'monthly'], true), 422);
        $start = (string) $request->input('from', now()->startOfDay()->toDateString());
        $end = (string) $request->input('to', $start);
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) && $start <= $end, 422);

        return [$granularity, $start, $end];
    }
}
