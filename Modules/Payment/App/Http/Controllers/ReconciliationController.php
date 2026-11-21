<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Http\Requests\Reconciliation\ReconciliationCommandRequest;
use Modules\Payment\App\Http\Requests\Reconciliation\ReconciliationIndexRequest;
use Modules\Payment\App\Reconciliation\ReconciliationDeskInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ReconciliationController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly ReconciliationDeskInterface $desk,
        private readonly TenantContextInterface $tenant,
        private readonly PaymentServiceInterface $payments,
    ) {}

    public function index(ReconciliationIndexRequest $request, string $area): JsonResponse
    {
        $filters = $request->validated();
        $admin = $request->routeIs('admin-api.*');
        $actor = $admin ? null : $request->user('tenant-api');
        $tenant = $admin ? ($filters['tenant_id'] ?? null) : ($this->tenant->id() ?? throw new ModelNotFoundException);

        return $this->successResponse($this->desk->index($area, $tenant === null ? null : (int) $tenant, $filters,
            $this->review($actor, $area), $this->replace($actor, $area)));
    }

    public function show(ReconciliationIndexRequest $request, string $case, string $area): JsonResponse
    {
        $admin = $request->routeIs('admin-api.*');
        $actor = $admin ? null : $request->user('tenant-api');
        $tenant = $admin ? $request->validated('tenant_id') : ($this->tenant->id() ?? throw new ModelNotFoundException);

        return $this->successResponse($this->desk->show($area, $tenant === null ? null : (int) $tenant, $case,
            $this->review($actor, $area), $this->replace($actor, $area)));
    }

    public function command(ReconciliationCommandRequest $request, string $case, string $area, string $action): JsonResponse
    {
        $actor = $request->user('tenant-api');
        try {
            $data = $this->desk->command($area, $this->tenant->id() ?? throw new ModelNotFoundException, $case,
                (int) $actor->getAuthIdentifier(), $action, $request->validated(),
                $this->review($actor, $area), $this->replace($actor, $area));

            return $this->successResponse($data, '', $action === 'assign' ? 200 : 202);
        } catch (HttpException $error) {
            return $this->errorResponse([], $error->getMessage(), $error->getStatusCode());
        }
    }

    /**
     * BE-3 item 4: replay a stored unmatched webhook event once it resolves
     * to a payment. Tenant callers may only replay events resolving to their
     * own payments (404 otherwise — matches the cross-tenant convention);
     * unresolved events are admin-only and the admin gets the outcome.
     */
    public function replayUnmatchedEvent(Request $request, string $area, int $event): JsonResponse
    {
        $admin = $request->routeIs('admin-api.*');
        $tenantId = null;
        if (! $admin) {
            $tenantId = (int) ($this->tenant->id() ?? throw new ModelNotFoundException);
        }

        $result = $this->payments->replayUnmatchedEvent($event, $tenantId);

        return $this->successResponse($result, ($result['matched'] ?? false) === true
            ? __('payment::app.webhook.replay-dispatched')
            : __('payment::app.webhook.replay-unmatched'), 202);
    }

    private function review(?TenantAdmin $actor, string $area): bool
    {
        return $actor?->hasPermission($area.'-reconciliation.review') ?? false;
    }

    private function replace(?TenantAdmin $actor, string $area): bool
    {
        return $area === 'refund' && ($actor?->hasPermission('refund-reconciliation.retry') ?? false);
    }
}
