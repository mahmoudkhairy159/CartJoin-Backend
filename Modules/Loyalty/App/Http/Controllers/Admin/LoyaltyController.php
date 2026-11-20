<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\App\Http\Requests\Admin\UpdateRiskAlertRequest;
use Modules\Tenant\App\Models\Tenant;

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
        return $this->successResponse($this->reporting->platformOverview(
            $request->only(['tenant_id', 'tenantId']),
            ApiPagination::limit($request->query('per_page')),
        ));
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

        // Display-only: one bounded lookup so each queued job row carries the
        // tenant's readable name beside its id.
        $tenantNames = $this->tenantNamesFor($tenantIds);

        $jobs = [];
        foreach ($tenantIds as $tenantId) {
            $jobs[] = $this->reporting->queueReconciliation($tenantId, 'admin-api', (int) $request->user()->id)
                + ['tenant_name' => $tenantNames[$tenantId] ?? null];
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
        $tenantNames = $this->tenantNamesFor($tenantIds);

        return $this->successResponse([
            'tenants_checked' => count($tenantIds),
            'mismatches' => null,
            'results' => array_map(
                fn (int $id): array => [
                    'tenant_id' => $id,
                    'tenant_name' => $tenantNames[$id] ?? null,
                    'mismatches' => null,
                ],
                $tenantIds
            ),
        ]);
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

    public function riskAlerts(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->platformRiskAlerts($request->all(), (int) $request->integer('per_page', 15))
        );
    }

    /**
     * One query for the (few) matching tenants; translatable names resolved
     * through the accessor with translations preloaded.
     *
     * @param  list<int>  $tenantIds
     * @return array<int, string|null>
     */
    private function tenantNamesFor(array $tenantIds): array
    {
        if ($tenantIds === []) {
            return [];
        }

        return Tenant::query()
            ->with('translations')
            ->whereIn('id', $tenantIds)
            ->get()
            ->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $tenant->name])
            ->all();
    }
}
