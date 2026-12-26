<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\App\Http\Requests\Admin\PlatformOverviewRequest;
use Modules\Loyalty\App\Http\Requests\Admin\PlatformRiskAlertsRequest;
use Modules\Loyalty\App\Http\Requests\Admin\PreviewReconciliationRequest;
use Modules\Loyalty\App\Http\Requests\Admin\QueueReconciliationRequest;
use Modules\Loyalty\App\Http\Requests\Admin\UpdateRiskAlertRequest;

final class LoyaltyController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly LoyaltyReportingServiceInterface $reporting)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
    }

    public function overview(PlatformOverviewRequest $request): JsonResponse
    {
        return $this->successResponse($this->reporting->platformOverview(
            $request->validated(), (int) $request->validated('per_page', 15),
        ));
    }

    public function queueReconciliation(QueueReconciliationRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->queuePlatformReconciliation($request->tenantId(), (int) $request->user()->id),
            __('loyalty::app.reconciliation.queued'),
            202,
        );
    }

    public function reconciliationPreview(PreviewReconciliationRequest $request): JsonResponse
    {
        return $this->successResponse($this->reporting->previewPlatformReconciliation($request->tenantId()));
    }

    public function reconciliationRun(string $run): JsonResponse
    {
        return $this->successResponse($this->reporting->platformReconciliationRun($run));
    }

    public function updateRiskAlert(UpdateRiskAlertRequest $request, string $alert): JsonResponse
    {
        return $this->successResponse($this->reporting->updateRiskAlert($alert, (int) $request->user()->id,
            $request->integer('status'), (string) $request->validated('reason')));
    }

    public function riskAlerts(PlatformRiskAlertsRequest $request): JsonResponse
    {
        return $this->successResponse($this->reporting->platformRiskAlerts(
            $request->validated(), (int) $request->validated('per_page', 15),
        ));
    }
}
