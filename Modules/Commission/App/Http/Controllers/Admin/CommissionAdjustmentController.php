<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Http\Requests\Admin\CommissionAdjustment\StoreCommissionAdjustmentRequest;
use Modules\Commission\App\Http\Resources\Tenant\CommissionAdjustment\CommissionAdjustmentCollection;
use Modules\Commission\App\Http\Resources\Tenant\CommissionAdjustment\CommissionAdjustmentResource;
use Modules\Commission\App\Models\CommissionAdjustment;

class CommissionAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly CommissionServiceInterface $commissionService,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:commission.show')->only(['index']);
        $this->middleware('permission:commission.adjust')->only(['store']);
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = CommissionAdjustment::query()
            // Display-only enrichment: `vendor_name` is a whenLoaded field on
            // the shared resource, so it stays absent without this load.
            ->with(['vendor.translations', 'currency:id,code'])
            ->filter($request->query())
            ->orderByDesc('created_at')
            ->paginate(ApiPagination::limit((int) $request->get('per_page', 15)));

        return $this->successResponse(
            new CommissionAdjustmentCollection($paginator),
            __('commission::app.adjustments.list-retrieved'),
        );
    }

    public function store(StoreCommissionAdjustmentRequest $request): JsonResponse
    {
        $user = Auth::guard('admin-api')->user();
        $validated = $request->validated();

        $adjustment = $this->commissionService->recordAdjustment(new CommissionAdjustmentData(
            tenantId: (int) $validated['tenant_id'],
            vendorId: (int) $validated['vendor_id'],
            currencyId: (int) $validated['currency_id'],
            amount: $validated['amount'],
            type: CommissionAdjustmentType::from((int) $validated['type']),
            idempotencyKey: $validated['idempotency_key'] ?? $validated['metadata']['idempotency_key'],
            reason: $validated['reason'] ?? null,
            orderId: isset($validated['order_id']) ? (int) $validated['order_id'] : null,
            orderItemId: isset($validated['order_item_id']) ? (int) $validated['order_item_id'] : null,
            orderItemCommissionId: isset($validated['order_item_commission_id']) ? (int) $validated['order_item_commission_id'] : null,
            metadata: $request->input('metadata'),
            actorId: $user?->id,
            actorType: $user ? get_class($user) : null,
        ));

        return $this->successResponse(
            new CommissionAdjustmentResource($adjustment),
            __($adjustment->wasRecentlyCreated ? 'commission::app.adjustments.created' : 'commission::app.adjustments.already-recorded'),
            $adjustment->wasRecentlyCreated ? 201 : 200,
        );
    }
}
