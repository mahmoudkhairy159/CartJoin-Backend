<?php

namespace Modules\User\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\User\User\UpdateFcmTokenRequest;
use Modules\User\App\Http\Requests\User\User\UpdateUserImageRequest;
use Modules\User\App\Http\Requests\User\User\UpdateUserLanguageRequest;
use Modules\User\App\Http\Requests\User\User\UpdateUserRequest;
use Modules\User\App\resources\Api\User\UserResource;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class UserController extends Controller
{
    use ApiResponseTrait;

    protected $userService;

    protected $_config;

    protected $guard;

    public function __construct(UserServiceInterface $userService)
    {
        $this->guard = 'user-api';

        if (! request()->has('token') || request()->input('token') === 'true') {
            request()->merge(['token' => 'true']);
        }

        Auth::setDefaultDriver($this->guard);

        $this->_config = request('_config');
        $this->userService = $userService;
        $this->middleware('auth:'.$this->guard)->except('getTestToken');
    }

    public function get()
    {
        try {
            $id = auth($this->guard)->id();
            $with = [
                'tenant',
                'fcmTokens',
            ];
            $withCount = [];
            $selected = [];
            $user = $this->userService->findOneById($id, $with, $selected, withCount: $withCount);
            $this->userService->updateUserLastLoginAt($user);
            if (! $user->is_active) {
                return $this->errorResponse(
                    [],
                    __('user::app.auth.inactive-account-message'),
                    400
                );
            } elseif ($user->blocked) {
                return $this->errorResponse(
                    [],
                    __('user::app.auth.blocked-account-message'),
                    400
                );
            }

            return $this->successResponse(
                new UserResource($user),
                '',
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

    public function updateImage(UpdateUserImageRequest $request)
    {
        try {
            $user = auth($this->guard)->user();
            $data = array_filter($request->validated());
            $updatedUser = $this->userService->updateUserImage($user->id, $data);

            return $this->successResponse(
                new UserResource($updatedUser),
                __('user::app.users.data-updated-successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function updateLanguage(UpdateUserLanguageRequest $request)
    {
        try {
            $user = auth($this->guard)->user();
            $data = array_filter($request->validated());
            $updatedUser = $this->userService->updateUserLanguage($user->id, $data);

            return $this->successResponse(
                new UserResource($updatedUser),
                __('user::app.users.data-updated-successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function setFcmToken(UpdateFcmTokenRequest $request)
    {
        try {
            // Use validated() to get original values before constructor merge
            $data = $request->validated();
            $updated = $this->userService->setFcmToken($data);
            if ($updated) {
                return $this->messageResponse(
                    __('user::app.users.updated-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('user::app.users.updated-failed'),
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

    public function logout()
    {
        try {
            auth()->guard($this->guard)->logout();

            return $this->messageResponse(
                __('user::app.auth.logout.logout_successfully'),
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

    public function getTestToken()
    {
        try {
            $user = $this->userService->first();
            $token = JWTAuth::fromUser($user);

            return $this->successResponse(

                [
                    'token' => $token,
                    'user' => new UserResource($user),
                ],
                '',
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

    public function updateUserRequest(UpdateUserRequest $request)
    {
        try {
            $user = auth($this->guard)->user();
            $data = array_filter($request->validated());
            $this->userService->updateOne($data, $user->id);
            $updatedUser = $this->userService->findOneById($user->id);

            return $this->successResponse(
                new UserResource($updatedUser),
                __('user::app.users.data-updated-successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Delete user account
     *
     * @return JsonResponse
     */
    public function deleteAccount()
    {
        try {
            $id = auth()->guard($this->guard)->id();
            $deleted = $this->userService->deleteUserAccount($id);
            if ($deleted) {
                auth()->guard($this->guard)->logout();

                return $this->messageResponse(
                    __('user::app.users.delete-account-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('user::app.users.delete-account-failed'),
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
}
