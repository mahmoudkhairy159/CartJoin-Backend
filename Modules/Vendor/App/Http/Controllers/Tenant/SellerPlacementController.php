<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Vendor\App\Contracts\SellerPlacementsInterface;
use Modules\Vendor\App\Http\Requests\Tenant\SellerPlacement\StoreSellerPlacementRequest;
use Modules\Vendor\App\Http\Requests\Tenant\SellerPlacement\VerifySellerPlacementRequest;

final class SellerPlacementController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly TenantContextInterface $context,
        private readonly SellerPlacementsInterface $placements,
    ) {}

    public function index(int $link): JsonResponse
    {
        return $this->successResponse($this->placements->list((int) $this->context->id(), $link));
    }

    public function store(StoreSellerPlacementRequest $request, int $link): JsonResponse
    {
        $id = $this->placements->create(
            (int) $this->context->id(),
            $link,
            (int) auth('tenant-api')->id(),
            $request->validated(),
        );

        return $this->successResponse(['id' => $id], '', 201);
    }

    public function verify(VerifySellerPlacementRequest $request, int $link, int $placement): JsonResponse
    {
        $this->placements->verify(
            (int) $this->context->id(),
            $link,
            $placement,
            (int) auth('tenant-api')->id(),
            $request->paymentReference(),
        );

        return $this->successResponse(null);
    }

    public function destroy(int $link, int $placement): JsonResponse
    {
        $this->placements->cancel((int) $this->context->id(), $link, $placement);

        return $this->successResponse(null);
    }
}
