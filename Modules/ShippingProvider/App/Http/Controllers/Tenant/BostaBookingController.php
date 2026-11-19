<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\ShippingProvider\App\Contracts\BostaBookingServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShipmentLabel\QueueBostaBookingRequest;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShipmentLabel\RecoverBostaBookingRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class BostaBookingController
{
    use ApiResponseTrait;

    public function __construct(private readonly BostaBookingServiceInterface $bookings, private readonly TenantContextInterface $context) {}

    public function store(QueueBostaBookingRequest $request, int $shipment): JsonResponse
    {
        return $this->successResponse($this->bookings->request((int) $this->context->id(), $shipment, (int) auth('tenant-api')->id(), $request->validated()), statusCode: 202);
    }

    public function show(int $shipment): JsonResponse
    {
        return $this->successResponse($this->bookings->show((int) $this->context->id(), $shipment));
    }

    public function recover(RecoverBostaBookingRequest $request, int $shipment): JsonResponse
    {
        return $this->successResponse($this->bookings->recover((int) $this->context->id(), $shipment, $request->validated('tracking_number')));
    }

    public function waybill(int $shipment): BinaryFileResponse
    {
        return response()->download($this->bookings->waybill((int) $this->context->id(), $shipment), 'bosta-waybill-'.$shipment.'.pdf', [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function withdraw(int $shipment): JsonResponse
    {
        return $this->successResponse($this->bookings->withdraw((int) $this->context->id(), $shipment));
    }
}
