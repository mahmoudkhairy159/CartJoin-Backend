<?php

namespace Modules\User\App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Trip\App\Enums\TripStatusEnum;
use Modules\Trip\App\resources\Admin\Trip\TripResource;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\Api\User\UpdateFcmTokenRequest;
use Modules\User\App\Http\Requests\Api\User\UpdateUserImageRequest;
use Modules\User\App\Http\Requests\Api\User\UpdateUserLanguageRequest;
use Modules\User\App\Http\Requests\Api\User\UpdateUserRequest;
use Modules\User\App\resources\Api\User\UserCollection;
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
                'children',
                'fcmTokens',
                'tenantContract.branches',
                'tenantContract.transportationContractVehicleTypes.vehicleModel.brand',
                'tenantContract.specialContractVehicleTypes.vehicleModel.brand',
                'tenantContract.dynamicContractVehicleTypes.vehicleModel.brand',
                'tenantContract.additionalRequests.translations',
            ];
            $withCount = ['children'];
            $selected = [];
            $user = $this->userService->findUser($id, $with, $selected, withCount: $withCount);
            $this->userService->updateUserLastLoginAt($user);
            if (! $user->status) {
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
                __('app.something-went-wrong'),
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
                __('app.something-went-wrong'),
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
                __('app.something-went-wrong'),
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
                __('app.something-went-wrong'),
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
                __('app.something-went-wrong'),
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
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function updateUserRequest(UpdateUserRequest $request)
    {
        try {
            $user = auth($this->guard)->user();
            $data = array_filter($request->validated());
            $updatedUser = $this->userService->update($data, $user->id);

            return $this->successResponse(
                new UserResource($updatedUser),
                __('user::app.users.data-updated-successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Get user's parents
     */
    public function getUserParents()
    {
        try {
            $userId = auth($this->guard)->id();
            $with = [
                'tenant',
            ];
            $withCount = [];
            $selected = [];
            $filters = request()->only([
                'search',
                'status',
                'blocked',
                'tenantId',
                'verified',
                'createdBetween',
                'createdBy',
                'updatedBy',
                'deletedBy',
                'type',
                'address',
                'parentId',
                'childId',
            ]);
            $perPage = request()->get('per_page', 10);
            $parents = $this->userService->getUserParents($userId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            // Paginated results always return an object, so we check if there are no results
            if ($parents->total() === 0) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(
                new UserCollection($parents)
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Get user's children
     */
    public function getUserChildren()
    {
        try {
            $userId = auth($this->guard)->id();
            $with = [
                'tenant',
                'tenantContract' => function ($query) {
                    $query->select('id', 'code');
                },
            ];
            $withCount = [];
            $selected = [];
            $filters = request()->only([
                'search',
                'status',
                'blocked',
                'tenantId',
                'verified',
                'createdBetween',
                'createdBy',
                'updatedBy',
                'deletedBy',
                'type',
                'address',
                'parentId',
                'childId',
            ]);
            $perPage = request()->get('per_page', 10);
            $children = $this->userService->getUserChildren($userId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            // Paginated results always return an object, so we check if there are no results
            if ($children->total() === 0) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(
                new UserCollection($children)
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Get the authenticated user's current in-progress ride.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCurrentRide()
    {
        try {
            /** @var \Modules\User\App\Models\User $user */
            $user = auth($this->guard)->user();

            // Check for in-progress trip first
            $trip = $user->trips()
                ->where('trips.status', TripStatusEnum::IN_PROGRESS->value)
                ->orderBy('trips.created_at', 'desc')
                ->with([
                    'tenant',
                    'tenantBranch',
                    'tenantRoute',
                    'routeShift',
                    'driver',
                    'vehicle',
                    'stops',
                    'startPoint',
                    'endPoint',
                    'currentPoint',
                    'emergencyRequest',
                    'passengers.pickupTripStop',
                    'passengers.dropOffTripStop',
                ])->withCount('stops')
                ->first();

            if ($trip) {
                return $this->successResponse(
                    new TripResource($trip)
                );
            }

            // No active ride found
            return $this->messageResponse(
                __('user::app.rides.no-current-ride'),
                false,
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Delete user account
     *
     * @return \Illuminate\Http\JsonResponse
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
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
