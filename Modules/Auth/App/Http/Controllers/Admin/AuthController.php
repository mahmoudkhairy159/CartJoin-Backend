<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Http\Requests\Admin\UpdateFcmTokenRequest;
use Modules\Admin\App\Http\Requests\Auth\AdminLoginRequest;
use Modules\Admin\App\Http\Requests\Auth\AuthUpdateAdminRequest;
use Modules\Admin\App\resources\Admin\AdminResource;
use Modules\Auth\App\Contracts\Admin\AuthServiceInterface;

class AuthController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'admin-api';

    public function __construct(
        protected AuthServiceInterface $authService
    ) {
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:' . $this->guard)->except('create');
    }

    public function create(AdminLoginRequest $request)
    {
        try {
            $loginData = $this->authService->login($request->only(['identity', 'password']));

            return $this->successResponse([
                'admin'              => new AdminResource($loginData['admin']),
                'token'              => $loginData['token'],
                'expires_in_minutes' => $loginData['expires_in_minutes'],
            ], __('auth::app.admin.login.success'), 201);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                401 => $this->errorResponse(
                    ['username/email' => [__('auth::app.admin.login.failed')]],
                    __('auth::app.admin.login.validation_error'),
                    422
                ),
                400 => $this->errorResponse([], __('auth::app.admin.login.account_blocked'), 400),
                403 => $this->errorResponse([], __('auth::app.admin.login.account_inactive'), 403),
                429 => $this->errorResponse([], __('auth::app.admin.login.temporarily_blocked'), 429),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function get()
    {
        try {
            return $this->successResponse(
                new AdminResource($this->authService->getAuthenticatedAdmin()),
                __('auth::app.admin.profile.retrieved_successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function update(AuthUpdateAdminRequest $request)
    {
        try {
            $admin = $this->authService->updateProfile(
                $request->only('name', 'username', 'phone', 'email', 'birth_date', 'image', 'password')
            );

            return $this->successResponse(
                new AdminResource($admin),
                __('auth::app.admin.profile.updated_successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function destroy()
    {
        try {
            $this->authService->logout();

            return $this->messageResponse(__('auth::app.admin.logout.success'), true);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function refresh()
    {
        try {
            return $this->successResponse(
                $this->authService->refreshToken(),
                __('auth::app.admin.token.refresh_success'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function setFcmToken(UpdateFcmTokenRequest $request)
    {
        try {
            $updated = $this->authService->setFcmToken($request->validated());

            return $updated
                ? $this->messageResponse(__('auth::app.admin.fcm-token.updated-successfully'), true, 201)
                : $this->messageResponse(__('auth::app.admin.fcm-token.updated-failed'), false, 400);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function getFcmToken()
    {
        try {
            return $this->successResponse(
                $this->authService->getFcmToken(),
                __('auth::app.admin.fcm-token.retrieved-successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
