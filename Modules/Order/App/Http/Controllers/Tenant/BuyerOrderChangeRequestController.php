<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Order\App\Contracts\BuyerOrderChangeRequestServiceInterface;
use Modules\Order\App\Http\Requests\Tenant\Order\ChangeRequestPageRequest;
use Modules\Order\App\Http\Requests\Tenant\Order\ReviewBuyerOrderChangeRequest;
use Modules\Order\App\Http\Resources\Api\Order\BuyerOrderChangeRequestResource;

final class BuyerOrderChangeRequestController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly BuyerOrderChangeRequestServiceInterface $requests) {}

    public function index(ChangeRequestPageRequest $request, int $order): JsonResponse
    {
        $results = $this->requests->forStaffOrder($order, (int) $request->validated('page', 1));

        return $this->successResponse(BuyerOrderChangeRequestResource::page($results));
    }

    public function review(ReviewBuyerOrderChangeRequest $request, int $order, int $changeRequest): JsonResponse
    {
        $receipt = $this->requests->review($order, $changeRequest, (int) $request->user('tenant-api')->getAuthIdentifier(), $request->validated());

        return $this->successResponse(new BuyerOrderChangeRequestResource($receipt));
    }
}
