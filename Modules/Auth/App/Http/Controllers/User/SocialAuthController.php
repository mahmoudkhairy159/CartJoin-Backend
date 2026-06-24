<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\UserSocialLoginRequest;

class SocialAuthController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected AuthServiceInterface $authService
    ) {}

    public function socialLogin(UserSocialLoginRequest $request): JsonResponse
    {
        $result = $this->authService->socialLoginOrRegister(
            $request->input('provider'),
            $request->input('provider_token'),
            $request->only(['device_id', 'device_type', 'phone'])
        );

        return $result['success']
            ? $this->successResponse($result['data'], $result['message'], $result['status'])
            : $this->errorResponse($result['data'], $result['message'], $result['status']);
    }
}
