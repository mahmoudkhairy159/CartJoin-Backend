<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\resources\User\Shipment\ShipmentCollection;
use Modules\Shipping\App\resources\User\Shipment\ShipmentResource;

/**
 * User-facing shipment tracking. Resolves through the user's own order
 * (Principle I — wrong-user → 404, not 403).
 */
class ShipmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected ShipmentServiceInterface $shipmentService,
    ) {
        Auth::setDefaultDriver('user-api');

        $this->middleware('auth:user-api');
    }

    public function listForOrder(int $order): JsonResponse
    {
        try {
            $userId = (int) Auth::guard('user-api')->user()->id;
            $data = $this->shipmentService->listForUserOrder($userId, $order);

            return $this->successResponse(new ShipmentCollection($data));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }

    public function progress(int $order): JsonResponse
    {
        try {
            return $this->successResponse($this->shipmentService->progressForUserOrder((int) Auth::guard('user-api')->id(), $order));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }

    public function track(int $shipment): JsonResponse
    {
        try {
            $userId = (int) Auth::guard('user-api')->user()->id;
            $data = $this->shipmentService->findForUser($userId, $shipment);

            return $this->successResponse(new ShipmentResource($data));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }
}
