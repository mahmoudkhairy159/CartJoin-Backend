<?php

namespace Modules\User\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\User\User\UpdateUserNotificationSettingsRequest;
use Modules\User\App\resources\Api\User\UserNotificationSettingResource;

class UserNotificationSettingController extends Controller
{
    use ApiResponseTrait;

    protected $userService;

    protected $_config;

    protected $guard;

    public function __construct(UserServiceInterface $userService)
    {
        $this->guard = 'user-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userService = $userService;
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * @return JsonResponse
     */
    public function get()
    {
        try {
            $user = auth($this->guard)->user();
            $data = $this->userService->getUserNotificationSettings($user);

            return $this->successResponse(
                new UserNotificationSettingResource($data),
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

    public function update(UpdateUserNotificationSettingsRequest $request)
    {
        try {
            $user = auth($this->guard)->user();
            $data = $request->validated();

            $updated = $this->userService->updateUserNotificationSettings($user, $data);

            return $this->successResponse(
                new UserNotificationSettingResource($updated),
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
}
