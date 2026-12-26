<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Webhook;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\ShippingProvider\App\Contracts\BostaBookingServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Webhook\BostaWebhookRequest;

final class BostaWebhookController
{
    use ApiResponseTrait;

    public function __invoke(BostaWebhookRequest $request, BostaBookingServiceInterface $bookings, BostaReturnPickupServiceInterface $pickups): JsonResponse
    {
        $service = $request->validated('type') === 'CUSTOMER_RETURN_PICKUP' ? $pickups : $bookings;
        $service->receive($request->validated(), $request->secret());

        return $this->successResponse([], statusCode: 202);
    }
}
