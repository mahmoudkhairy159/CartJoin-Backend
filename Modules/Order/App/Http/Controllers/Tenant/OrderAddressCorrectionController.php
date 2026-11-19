<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Order\App\Contracts\OrderAddressCorrectionServiceInterface;
use Modules\Order\App\Http\Requests\Tenant\Order\CorrectShippingAddressRequest;
use Modules\Order\App\Http\Resources\Tenant\Order\OrderAddressCorrectionResource;

final class OrderAddressCorrectionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly OrderAddressCorrectionServiceInterface $corrections,
        private readonly TenantContextInterface $tenant,
    ) {}

    public function index(int $order): JsonResponse
    {
        $history = $this->corrections->history((int) $this->tenant->id(), $order);

        return $this->successResponse([
            'revision' => $history['revision'],
            'address' => $history['address'],
            'editable' => $history['editable'],
            'receipts' => OrderAddressCorrectionResource::collection($history['receipts']),
        ]);
    }

    public function store(CorrectShippingAddressRequest $request, int $order): JsonResponse
    {
        $receipt = $this->corrections->correct(
            (int) $this->tenant->id(),
            $order,
            (int) $request->user('tenant-api')->getAuthIdentifier(),
            $request->validated(),
        );

        return $this->successResponse(new OrderAddressCorrectionResource($receipt), __('order::amendments.address-recorded'));
    }
}
