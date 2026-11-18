<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;
use Modules\Cart\App\Http\Requests\User\GuestTrackingRequest;

final class GuestTrackingController
{
    use ApiResponseTrait;

    public function __construct(private readonly GuestShoppingServiceInterface $guests, private readonly TenantContextInterface $tenant) {}

    public function requestCode(GuestTrackingRequest $request): JsonResponse
    {
        abort_if($this->tenant->id() === null, 404);
        $this->guests->requestTrackingCode((int) $this->tenant->id(), $request->validated('order_number'), $request->validated('phone'));

        return $this->successResponse(null, '', 202);
    }

    public function show(GuestTrackingRequest $request): JsonResponse
    {
        abort_if($this->tenant->id() === null, 404);
        $summary = $this->guests->trackOrder((int) $this->tenant->id(), $request->validated('order_number'), $request->validated('phone'), $request->validated('code'));

        return $this->successResponse($summary)->header('Cache-Control', 'private, no-store');
    }
}
