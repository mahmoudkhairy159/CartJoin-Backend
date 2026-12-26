<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionLedgerServiceInterface;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\DTOs\CommissionLedgerScope;
use Modules\Commission\App\Http\Requests\Admin\CommissionAdjustment\ListCommissionAdjustmentsRequest;
use Modules\Commission\App\Http\Requests\Admin\CommissionAdjustment\StoreCommissionAdjustmentRequest;
use Modules\Commission\App\Http\Resources\Tenant\CommissionAdjustment\CommissionAdjustmentCollection;
use Modules\Commission\App\Http\Resources\Tenant\CommissionAdjustment\CommissionAdjustmentResource;

class CommissionAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly CommissionLedgerServiceInterface $ledger,
        protected readonly CommissionServiceInterface $commissionService,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:commission.show')->only(['index']);
        $this->middleware('permission:commission.adjust')->only(['store']);
    }

    public function index(ListCommissionAdjustmentsRequest $request): JsonResponse
    {
        $paginator = $this->ledger->adjustments(
            CommissionLedgerScope::platform(),
            $request->validated(),
        );

        return $this->successResponse(
            new CommissionAdjustmentCollection($paginator),
            __('commission::app.adjustments.list-retrieved'),
        );
    }

    public function store(StoreCommissionAdjustmentRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $adjustment = $this->commissionService->recordAdjustment(CommissionAdjustmentData::fromValidated(
            (int) $validated['tenant_id'],
            $validated,
            $request->user('admin-api'),
        ));

        return $this->successResponse(
            new CommissionAdjustmentResource($adjustment),
            __($adjustment->wasRecentlyCreated ? 'commission::app.adjustments.created' : 'commission::app.adjustments.already-recorded'),
            $adjustment->wasRecentlyCreated ? 201 : 200,
        );
    }
}
