<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;

class GuestSessionController
{
    use ApiResponseTrait;

    public function __construct(private readonly GuestShoppingServiceInterface $guests) {}

    public function store(): JsonResponse
    {
        $tenantId = app(TenantContextInterface::class)->id();
        abort_if($tenantId === null, 404);

        return $this->successResponse($this->guests->start($tenantId), 'Guest basket ready.', 201);
    }

    public function merge(Request $request): JsonResponse
    {
        $tenantId = app(TenantContextInterface::class)->id();
        abort_if($tenantId === null, 404);
        $this->guests->merge((string) $request->header('X-Guest-Token', ''), $tenantId, (int) auth('user-api')->id());

        return $this->successResponse(null, 'Basket saved to your account.');
    }
}
