<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionRuleServiceInterface;
use Modules\Commission\App\Http\Requests\Tenant\CommissionRule\BulkCommissionRuleRequest;
use Modules\Commission\App\Http\Requests\Tenant\CommissionRule\StoreCommissionRuleRequest;
use Modules\Commission\App\Http\Requests\Tenant\CommissionRule\UpdateCommissionRuleRequest;
use Modules\Commission\App\Http\Requests\Tenant\ListCommissionRulesRequest;
use Modules\Commission\App\Http\Resources\Tenant\CommissionRule\CommissionRuleCollection;
use Modules\Commission\App\Http\Resources\Tenant\CommissionRule\CommissionRuleResource;

class CommissionRuleController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly CommissionRuleServiceInterface $ruleService,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:commission.manage');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListCommissionRulesRequest $request): JsonResponse
    {
        $paginator = $this->ruleService->listForTenant(
            $this->resolvedTenantId(),
            $request->filters(),
            (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(
            new CommissionRuleCollection($paginator),
            __('commission::app.rules.list-retrieved'),
        );
    }

    public function show(int $rule): JsonResponse
    {
        $found = $this->ruleService->findForTenant($rule, $this->resolvedTenantId());
        if (! $found) {
            abort(404, __('commission::app.rules.not-found'));
        }

        return $this->successResponse(
            new CommissionRuleResource($found),
            __('commission::app.rules.retrieved'),
        );
    }

    public function store(StoreCommissionRuleRequest $request): JsonResponse
    {
        $rule = $this->ruleService->create($this->resolvedTenantId(), $request->validated());

        return $this->successResponse(
            new CommissionRuleResource($rule),
            __('commission::app.rules.created'),
            201,
        );
    }

    public function update(UpdateCommissionRuleRequest $request, int $rule): JsonResponse
    {
        $updated = $this->ruleService->update($rule, $this->resolvedTenantId(), $request->validated());

        return $this->successResponse(
            new CommissionRuleResource($updated),
            __('commission::app.rules.updated'),
        );
    }

    public function storeBulk(BulkCommissionRuleRequest $request): JsonResponse
    {
        $rows = $this->ruleService->createBulk($this->resolvedTenantId(), $request->validated('rules'));

        return $this->successResponse(
            CommissionRuleResource::collection($rows),
            __('commission::app.rules.bulk-created'),
            201,
        );
    }

    public function activate(int $rule): JsonResponse
    {
        $updated = $this->ruleService->activate($rule, $this->resolvedTenantId());

        return $this->successResponse(
            new CommissionRuleResource($updated),
            __('commission::app.rules.activated'),
        );
    }

    public function deactivate(int $rule): JsonResponse
    {
        $updated = $this->ruleService->deactivate($rule, $this->resolvedTenantId());

        return $this->successResponse(
            new CommissionRuleResource($updated),
            __('commission::app.rules.deactivated'),
        );
    }

    public function destroy(int $rule): JsonResponse
    {
        $this->ruleService->delete($rule, $this->resolvedTenantId());

        return $this->messageResponse(__('commission::app.rules.deleted'), true, 200);
    }
}
