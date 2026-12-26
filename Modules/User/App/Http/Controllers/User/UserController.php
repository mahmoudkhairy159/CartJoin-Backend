<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\User\User\UpdateUserImageRequest;
use Modules\User\App\Http\Requests\User\User\UpdateUserLanguageRequest;
use Modules\User\App\Http\Requests\User\User\UpdateUserPreferencesRequest;
use Modules\User\App\Http\Requests\User\User\UpdateUserRequest;
use Modules\User\App\resources\User\User\UserResource;

class UserController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly UserServiceInterface $userService)
    {
        $this->middleware('auth:user-api');
    }

    public function get(): JsonResponse
    {
        try {
            $user = $this->userService->findOneById((int) Auth::guard('user-api')->id(), ['tenant', 'fcmTokens']);
            $this->userService->updateUserLastLoginAt($user);
            if (! $user->is_active) {
                return $this->errorResponse([], __('user::app.auth.inactive-account-message'), 400);
            }
            if ($user->blocked) {
                return $this->errorResponse([], __('user::app.auth.blocked-account-message'), 400);
            }

            return $this->successResponse(new UserResource($user));
        } catch (Exception $error) {
            return $this->profileError($error);
        }
    }

    public function updateImage(UpdateUserImageRequest $request): JsonResponse
    {
        return $this->updatedProfile(fn (int $id) => $this->userService->updateUserImage($id, $request->validated()));
    }

    public function updatePreferences(UpdateUserPreferencesRequest $request): JsonResponse
    {
        return $this->updatedProfile(fn (int $id) => $this->userService->updateUserPreferences($id, $request->validated()));
    }

    public function updateLanguage(UpdateUserLanguageRequest $request): JsonResponse
    {
        return $this->updatedProfile(fn (int $id) => $this->userService->updateUserLanguage($id, $request->validated()));
    }

    public function update(UpdateUserRequest $request): JsonResponse
    {
        return $this->updatedProfile(function (int $id) use ($request) {
            $this->userService->updateOne($request->validated(), $id);

            return $this->userService->findOneById($id);
        });
    }

    private function updatedProfile(callable $update): JsonResponse
    {
        try {
            $user = $update((int) Auth::guard('user-api')->id());

            return $this->successResponse(new UserResource($user), __('user::app.users.data-updated-successfully'));
        } catch (Exception $error) {
            return $this->profileError($error);
        }
    }

    private function profileError(Exception $error): JsonResponse
    {
        report($error);

        return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
    }
}
