<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\ResetPasswordRequest;

class ResetPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $result = $this->passwordResetService->resetPassword($request);

        return $result['success']
            ? $this->successResponse($result['data'], $result['message'], $result['status'])
            : $this->errorResponse($result['data'], $result['message'], $result['status']);
    }

    public function verify(Request $request): JsonResponse
    {
        $result = $this->passwordResetService->verifyOtp($request->only(['identity', 'code', 'phone']));

        return $result['success']
            ? $this->successResponse($result['data'], $result['message'], $result['status'])
            : $this->errorResponse($result['data'], $result['message'], $result['status']);
    }
}
