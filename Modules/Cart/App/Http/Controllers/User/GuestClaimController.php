<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;
use Modules\Cart\App\Http\Requests\User\GuestClaimRequest;

class GuestClaimController
{
    use ApiResponseTrait;

    public function __construct(private readonly GuestShoppingServiceInterface $guests) {}

    public function requestCode(Request $request): JsonResponse
    {
        $this->guests->requestClaim($request->attributes->get('guest.shopping'));

        return $this->successResponse(null, 'A verification code has been requested for your purchase phone.');
    }

    public function claim(GuestClaimRequest $request): JsonResponse
    {
        $this->guests->claim($request->attributes->get('guest.shopping'), $request->validated());

        return $this->successResponse(null, 'Purchases saved. Sign in with your phone and password.');
    }
}
