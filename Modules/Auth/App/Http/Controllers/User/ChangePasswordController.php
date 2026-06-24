<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\ChangePasswordRequest;

class ChangePasswordController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'user-api';

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:' . $this->guard);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $user      = auth($this->guard)->user();

            $this->passwordResetService->changePassword(
                $user,
                $validated['old_password'],
                $validated['password']
            );

            return $this->successResponse([], __('auth::app.user.password.updated_successfully'));
        } catch (Exception $e) {
            return $e->getCode() === 422
                ? $this->errorResponse([], __('auth::app.user.password.invalid_old_password'), 422)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
