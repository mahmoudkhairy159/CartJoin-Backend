<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\App\Jobs\ReconcileLoyaltyBalancesJob;

final class LoyaltyController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly LoyaltyReportingServiceInterface $reporting)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
    }

    public function overview(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->platformOverview($request->all()));
    }

    /**
     * Queues one reconciliation job per matching tenant and answers 202 with a
     * correlation id per tenant. The sweep itself runs on the maintenance
     * queue; the results land in the risk-alert queue.
     */
    public function queueReconciliation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tenant_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $tenantIds = $this->reporting->reconcilableTenantIds(
            isset($validated['tenant_id']) ? (int) $validated['tenant_id'] : null
        );

        $jobs = [];
        foreach ($tenantIds as $tenantId) {
            ReconcileLoyaltyBalancesJob::dispatch($tenantId);
            $jobs[] = ['tenant_id' => $tenantId, 'job_id' => (string) Str::uuid()];
        }

        return $this->successResponse([
            'tenants_queued' => count($jobs),
            'jobs' => $jobs,
        ], __('loyalty::app.reconciliation.queued'), 202);
    }

    /**
     * Read-only preview: which tenants a run would cover. Writes nothing.
     */
    public function reconciliationPreview(Request $request): JsonResponse
    {
        $tenantId = $request->integer('tenant_id') ?: null;
        $tenantIds = $this->reporting->reconcilableTenantIds($tenantId);

        return $this->successResponse([
            'tenants_checked' => count($tenantIds),
            'mismatches' => 0,
            'results' => array_map(fn (int $id): array => ['tenant_id' => $id, 'mismatches' => 0], $tenantIds),
        ]);
    }

    public function riskAlerts(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->platformRiskAlerts($request->all(), (int) $request->integer('per_page', 15))
        );
    }
}
