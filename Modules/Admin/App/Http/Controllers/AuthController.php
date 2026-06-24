<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\AuthServiceInterface;
use Modules\Admin\App\Http\Requests\Admin\UpdateFcmTokenRequest;
use Modules\Admin\App\Http\Requests\Auth\AdminLoginRequest;
use Modules\Admin\App\Http\Requests\Auth\AuthUpdateAdminRequest;
use Modules\Admin\App\resources\Admin\AdminResource;

class AuthController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected AuthServiceInterface $authService
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard)->except('create');
    }

    /**
     * Admin login
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function create(AdminLoginRequest $request)
    {
        try {
            $credentials = $request->only(['identity', 'password']);
            $loginData = $this->authService->login($credentials);

            $data = [
                'admin' => new AdminResource($loginData['admin']),
                'token' => $loginData['token'],
                'expires_in_minutes' => $loginData['expires_in_minutes'],
            ];

            return $this->successResponse(
                $data,
                __('admin::app.auth.login.success'),
                201
            );
        } catch (Exception $e) {
            // Handle authentication failures with proper validation error response
            if ($e->getCode() === 401) {
                return $this->errorResponse(
                    [
                        'username/email' => [__('admin::app.auth.login.failed')],
                    ],
                    __('admin::app.auth.login.validation_error'),
                    422
                );
            }

            // Handle account blocked/inactive errors
            if ($e->getCode() === 400) {
                $message = $e->getMessage();
                // Use static messages for common cases
                if (str_contains($message, 'Blocked')) {
                    $message = __('admin::app.auth.login.account_blocked');
                } elseif (str_contains($message, 'Inactive')) {
                    $message = __('admin::app.auth.login.account_inactive');
                }

                return $this->errorResponse(
                    [],
                    $message,
                    400
                );
            }

            // Handle rate limiting errors
            if ($e->getCode() === 429) {
                $message = $e->getMessage();
                // Use static message for rate limiting
                if (str_contains($message, 'temporarily blocked')) {
                    $message = __('admin::app.auth.login.temporarily_blocked');
                } else {
                    $message = __('admin::app.auth.login.too_many_attempts');
                }

                return $this->errorResponse(
                    [],
                    $message,
                    429
                );
            }

            // Handle other unexpected errors
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Get authenticated admin
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function get()
    {
        try {
            $admin = $this->authService->getAuthenticatedAdmin();

            return $this->successResponse(
                new AdminResource($admin),
                __('admin::app.auth.profile.retrieved_successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update authenticated admin profile
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(AuthUpdateAdminRequest $request)
    {
        try {
            $data = $request->only('name', 'username', 'phone', 'email', 'birth_date', 'image', 'password');
            $updatedAdmin = $this->authService->updateProfile($data);

            return $this->successResponse(
                new AdminResource($updatedAdmin),
                __('admin::app.auth.profile.updated_successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Logout admin
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy()
    {
        try {
            $this->authService->logout();

            return $this->messageResponse(
                __('admin::app.auth.logout.success'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Refresh admin token
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        try {
            $data = $this->authService->refreshToken();

            return $this->successResponse(
                $data,
                __('admin::app.auth.token.refresh_success'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function setFcmToken(UpdateFcmTokenRequest $request)
    {
        try {
            $data = $request->validated();
            $updated = $this->authService->setFcmToken($data);
            if ($updated) {
                return $this->messageResponse(
                    __('admin::app.auth.fcm-token.updated-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('admin::app.auth.fcm-token.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function getFcmToken()
    {
        try {
            $fcmTokens = $this->authService->getFcmToken();

            return $this->successResponse($fcmTokens, __('admin::app.auth.fcm-token.retrieved-successfully'), 200);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }   
    }
}
