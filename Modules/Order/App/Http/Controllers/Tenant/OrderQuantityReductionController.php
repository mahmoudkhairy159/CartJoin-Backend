<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Order\App\Contracts\OrderQuantityReductionServiceInterface;
use Modules\Order\App\Http\Requests\Tenant\Order\AbandonOrderQuantityReductionRequest;
use Modules\Order\App\Http\Requests\Tenant\Order\ReduceOrderQuantityRequest;
use Modules\Order\App\Http\Resources\Tenant\Order\OrderQuantityReductionResource;

final class OrderQuantityReductionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly OrderQuantityReductionServiceInterface $reductions,
        private readonly TenantContextInterface $tenant,
    ) {}

    public function index(int $order): JsonResponse
    {
        $history = $this->reductions->history((int) $this->tenant->id(), $order);

        return $this->successResponse([
            'revision' => $history['revision'],
            'editable' => $history['editable'],
            'lines' => $history['lines'],
            'receipts' => OrderQuantityReductionResource::collection($history['receipts']),
        ]);
    }

    public function store(ReduceOrderQuantityRequest $request, int $order): JsonResponse
    {
        $receipt = $this->reductions->request((int) $this->tenant->id(), $order,
            (int) $request->user('tenant-api')->getAuthIdentifier(), $request->validated());

        return $this->successResponse(new OrderQuantityReductionResource($receipt), __('order::amendments.reduction-recorded'), 202);
    }

    public function abandon(AbandonOrderQuantityReductionRequest $request, int $order, int $reduction): JsonResponse
    {
        $receipt = $this->reductions->abandon((int) $this->tenant->id(), $order, $reduction,
            (int) $request->user('tenant-api')->getAuthIdentifier(), $request->validated());

        return $this->successResponse(new OrderQuantityReductionResource($receipt), __('order::amendments.reduction-abandoned'));
    }
}
