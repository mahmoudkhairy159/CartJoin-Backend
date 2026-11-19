<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;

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
}
