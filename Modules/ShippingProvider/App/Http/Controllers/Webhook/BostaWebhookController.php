<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Webhook;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\ShippingProvider\App\Contracts\BostaBookingServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;

final class BostaWebhookController
{
    use ApiResponseTrait;

    public function __invoke(Request $request, BostaBookingServiceInterface $bookings, BostaReturnPickupServiceInterface $pickups): JsonResponse
    {
        $secret = (string) $request->header('X-CartJoin-Bosta-Authorization');
        abort_unless(strlen($secret) >= 32 && strlen($secret) <= 256, 401);
        $payload = $request->validate([
            'businessReference' => ['required', 'uuid'],
            '_id' => ['required', 'string', 'max:90'],
            'trackingNumber' => ['required', 'regex:/^[A-Za-z0-9_-]{1,90}$/D'],
            'state' => ['required', 'integer', 'between:1,1024'],
            'timeStamp' => ['required', 'integer', 'between:946684800000,4102444800000'],
            'type' => ['required', 'in:SEND,RTO,CUSTOMER_RETURN_PICKUP'],
            'exceptionCode' => ['sometimes', 'nullable', 'integer', 'between:0,65535'],
            'numberOfAttempts' => ['sometimes', 'nullable', 'integer', 'between:0,65535'],
            'cod' => ['sometimes', 'nullable', 'regex:/^\d{1,5}(\.\d{1,2})?$/D'],
        ]);
        abort_if($payload['type'] === 'RTO' && ! in_array((int) $payload['state'], [41, 46, 47, 48, 49, 100, 101, 102, 103, 104, 105], true), 422);
        if ($payload['type'] === 'CUSTOMER_RETURN_PICKUP') {
            abort_unless(in_array((int) $payload['state'], [10, 20, 22, 23, 24, 30, 41, 46, 47, 48, 49, 100, 101, 102, 103, 104, 105], true), 422);
            $pickups->receive($payload, $secret);
        } else {
            $bookings->receive($payload, $secret);
        }

        return $this->successResponse([], statusCode: 202);
    }
}
