<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Api;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Order\App\Contracts\BuyerOrderChangeRequestServiceInterface;
use Modules\Order\App\Http\Requests\Api\Order\ChangeRequestPageRequest;
use Modules\Order\App\Http\Requests\Api\Order\SubmitBuyerOrderChangeRequest;
use Modules\Order\App\Http\Resources\Api\Order\BuyerOrderChangeRequestResource;

final class BuyerOrderChangeRequestController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly BuyerOrderChangeRequestServiceInterface $requests) {}

    public function history(ChangeRequestPageRequest $request): JsonResponse
    {
        $results = $this->requests->forBuyer((int) $request->user('user-api')->getAuthIdentifier(), (int) $request->validated('page', 1));

        return $this->successResponse(BuyerOrderChangeRequestResource::page($results));
    }

    public function index(ChangeRequestPageRequest $request, int $invoice, int $order): JsonResponse
    {
        $results = $this->requests->forBuyerOrder(
            (int) $request->user('user-api')->getAuthIdentifier(), $invoice, $order, (int) $request->validated('page', 1),
        );

        return $this->successResponse([
            ...BuyerOrderChangeRequestResource::page($results['requests']),
            'eligible_items' => $results['eligible_items'],
        ]);
    }

    public function store(SubmitBuyerOrderChangeRequest $request, int $invoice, int $order): JsonResponse
    {
        $receipt = $this->requests->submit((int) $request->user('user-api')->getAuthIdentifier(), $invoice, $order, $request->validated());

        return $this->successResponse(new BuyerOrderChangeRequestResource($receipt['request']), statusCode: $receipt['created'] ? 201 : 200);
    }
}
