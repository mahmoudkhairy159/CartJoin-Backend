<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Modules\ShippingProvider\App\Contracts\DhlTrackingServiceInterface;
use Modules\ShippingProvider\App\Exceptions\DhlTrackingException;

final readonly class DhlTrackingController
{
    use ApiResponseTrait;

    public function __construct(private DhlTrackingServiceInterface $tracking, private TenantContextInterface $context) {}

    public function __invoke(int $shipment, int $label): JsonResponse
    {
        try {
            $response = $this->successResponse($this->tracking->trackingForLabel((int) $this->context->id(), $shipment, $label));
        } catch (ModelNotFoundException) {
            $response = $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (DhlTrackingException $error) {
            $response = $this->errorResponse([], $error->getMessage(), $error->statusCode);
        }

        return $response->header('Cache-Control', 'private, no-store');
    }
}
