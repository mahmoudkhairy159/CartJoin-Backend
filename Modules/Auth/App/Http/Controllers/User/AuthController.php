<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\LoginRequest;

class AuthController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'user-api';

    public function __construct(
        protected AuthServiceInterface $authService
    ) {
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:' . $this->guard)->only(['refresh', 'destroy', 'me', 'setFcmToken', 'deleteAccount']);
    }

    /** User login */
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login($request->only(['identity', 'password']));

        if ($result['success']) {
            return $this->successResponse($result['data'], $result['message'], $result['status']);
        }

        if ($result['status'] == 401) {
            return $this->errorResponse(
                ['email' => [__('auth::app.user.login.invalid_credentials')]],
                __('auth::app.user.login.validation_error'),
                422
            );
        }

        return $this->errorResponse($result['data'], $result['message'], $result['status']);
    }

    /** Logout */
    public function destroy(): JsonResponse
    {
        try {
            $this->authService->logout();

            return $this->messageResponse(__('auth::app.user.logout.success'), true);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /** Refresh JWT token */
    public function refresh(): JsonResponse
    {
        try {
            return $this->successResponse(
                $this->authService->refreshToken(),
                __('auth::app.user.token.refresh_success'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse([], __('auth::app.user.token.refresh_failed'), 500);
        }
    }

    /** FCM token update */
    public function setFcmToken(\Modules\User\App\Http\Requests\User\User\UpdateFcmTokenRequest $request): JsonResponse
    {
        try {
            $this->authService->setFcmToken($request->validated());

            return $this->messageResponse(__('auth::app.user.fcm-token.updated-successfully'), true, 201);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /** Soft-delete account */
    public function deleteAccount(): JsonResponse
    {
        try {
            $id      = auth()->guard($this->guard)->id();
            $deleted = $this->authService->deleteAccount($id);

            return $deleted
                ? $this->messageResponse(__('auth::app.user.account.delete-successfully'), true)
                : $this->messageResponse(__('auth::app.user.account.delete-failed'), false, 400);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /** Test token (dev/QA only) */
    public function getTestToken(): JsonResponse
    {
        try {
            return $this->successResponse($this->authService->getTestToken());
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
