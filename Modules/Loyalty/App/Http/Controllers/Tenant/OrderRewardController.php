<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Loyalty\App\Http\Requests\Tenant\Account\RetryOrderRewardsRequest;
use Modules\Loyalty\App\Http\Resources\Tenant\OrderRewardWorkResource;

final class OrderRewardController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly OrderRewardReconciliationInterface $rewards,
        private readonly TenantContextInterface $context) {}

    public function index(): JsonResponse
    {
        return $this->successResponse(OrderRewardWorkResource::collection($this->rewards->attention((int) $this->context->id())));
    }

    public function retry(RetryOrderRewardsRequest $request, int $order): JsonResponse
    {
        $this->rewards->retry((int) $this->context->id(), $order, (int) Auth::guard('tenant-api')->id(), (string) $request->validated('reason'));

        return $this->successResponse(['queued' => true]);
    }
}
