<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\SettlementPayout\App\Contracts\SettlementFinanceExceptionServiceInterface;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReviewAction;
use Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementException\ListSettlementFinanceExceptionsRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementException\ReviewSettlementFinanceExceptionRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementException\SettlementFinanceExceptionCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementException\SettlementFinanceExceptionResource;

final class SettlementFinanceExceptionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly SettlementFinanceExceptionServiceInterface $exceptions,
        private readonly TenantContextInterface $tenantContext,
    ) {}

    public function index(ListSettlementFinanceExceptionsRequest $request): JsonResponse
    {
        return $this->successResponse(new SettlementFinanceExceptionCollection($this->exceptions->list(
            $this->tenantId(),
            $request->safe()->only(['vendor_id', 'currency_id', 'status']),
            (int) $request->validated('per_page', 15),
            (int) $request->validated('page', 1),
        )));
    }

    public function show(int $exception): JsonResponse
    {
        return $this->successResponse(new SettlementFinanceExceptionResource($this->exceptions->find($this->tenantId(), $exception)));
    }

    public function review(ReviewSettlementFinanceExceptionRequest $request, int $exception): JsonResponse
    {
        $action = SettlementExceptionReviewAction::fromKey($request->validated('action'));
        if ($action === SettlementExceptionReviewAction::APPROVE_SUBSIDY) {
            abort_unless($request->user('tenant-api')->hasPermission('settlement-exceptions.approve-subsidy'), 403);
        }

        return $this->successResponse(new SettlementFinanceExceptionResource($this->exceptions->review(
            $this->tenantId(),
            $exception,
            (int) $request->user('tenant-api')->getAuthIdentifier(),
            $action,
            $request->validated('note'),
        )));
    }

    private function tenantId(): int
    {
        return $this->tenantContext->id() ?? throw new TenantContextMissing(self::class);
    }
}
