<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Tenant\RecoverBostaReturnPickupRequest;

final readonly class BostaReturnPickupController
{
    use ApiResponseTrait;

    public function __construct(private BostaReturnPickupServiceInterface $pickups) {}

    public function show(int $return): JsonResponse
    {
        return $this->successResponse($this->pickups->show(auth('tenant-api')->user(), $return));
    }

    public function queue(int $return): JsonResponse
    {
        return $this->successResponse($this->pickups->queue(auth('tenant-api')->user(), $return), statusCode: 202);
    }

    public function withdraw(int $return): JsonResponse
    {
        return $this->successResponse($this->pickups->withdraw(auth('tenant-api')->user(), $return));
    }

    public function recover(RecoverBostaReturnPickupRequest $request, int $return): JsonResponse
    {
        return $this->successResponse($this->pickups->recover(
            auth('tenant-api')->user(), $return, $request->validated('tracking_number'), (int) $request->validated('revision'),
        ));
    }
}
