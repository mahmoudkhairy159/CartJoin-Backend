<?php

namespace Modules\User\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\TenantRoute\App\resources\Tenant\RouteShift\BaseRouteShift\BaseRouteShiftCollection;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\Tenant\User\AssignChildRequest;
use Modules\User\App\Http\Requests\Tenant\User\AssignParentRequest;
use Modules\User\App\Http\Requests\Tenant\User\ImportUsersRequest;
use Modules\User\App\Http\Requests\Tenant\User\StoreParentRequest;
use Modules\User\App\Http\Requests\Tenant\User\StoreUserRequest;
use Modules\User\App\Http\Requests\Tenant\User\UpdateUserRequest;
use Modules\User\App\resources\Tenant\User\UserCollection;
use Modules\User\App\resources\Tenant\User\UserDropdownCollection;
use Modules\User\App\resources\Tenant\User\UserDropdownResource;
use Modules\User\App\resources\Tenant\User\UserResource;

class UserController extends Controller
{
    use ApiResponseTrait;

    protected $userService;

    protected $_config;

    protected $guard;

    public function __construct(UserServiceInterface $userService)
    {
        $this->guard = 'tenant-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userService = $userService;

        // Apply auth middleware per route
        $this->middleware('auth:'.$this->guard);

        $this->middleware(['tenantPermission:users.show'])->only(['index', 'indexTenantUsers', 'show', 'getUserParents', 'getUserChildren']);
        $this->middleware(['tenantPermission:users.create'])->only(['store', 'importUsers', 'validateImportUsers', 'assignParent', 'createAndAssignParent', 'assignChild', 'createAndAssignChild']);
        $this->middleware(['tenantPermission:users.update'])->only(['update', 'toggleStatus', 'removeParent', 'removeChild']);
        $this->middleware(['tenantPermission:users.destroy'])->only(['destroy']);
        $this->middleware(['tenantPermission:users.export'])->only(['exportUsers']);
    }

    public function listDropdown()
    {
        try {
            $tenantId = (int) auth($this->guard)->user()->tenant_id;
            $with = [];
            $withCount = [];
            $selected = ['id', 'name', 'image'];
            $filters = request()->only([
                'search',
                'status',
                'blocked',
                'verified',
                'createdBetween',
                'createdBy',
                'updatedBy',
                'deletedBy',
                'type',
                'address',
                'parentId',
                'childId',
                'allowedToSendSpecialTripRequests',
                'allowedToSendDynamicTripRequests',
                'excludeRouteShiftPassengers',
                'excludeTripPassengers',
                'tenantContractId',
            ]);
            $filters['tenantId'] = $tenantId;

            $data = $this->userService->getAllUsers(
                $filters,
                $with,
                $selected,
                withCount: $withCount,
                perPage: AdminDropdown::perPageFromRequestDefault(10)
            );

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new UserDropdownCollection($data));
            }

            return $this->successResponse(UserDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**Introduction
    Issues
    Changelog
    FAQ

     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $with = [
                'tenant',
                'tenantContract' => function ($query) {
                    $query->select('id', 'code');
                },
            ];
            $withCount = ['routeShifts'];
            $selected = [];
            $filters = request()->all();
            $perPage = request()->get('per_page', 10);
            $data = $this->userService->getAllTenantUsers($tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new UserCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function indexTenantUsers($tenantId)
    {
        try {
            $authTenantId = auth($this->guard)->user()->tenant_id;
            if ((int) $tenantId !== (int) $authTenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $with = [
                'tenant',
                'tenantContract' => function ($query) {
                    $query->select('id', 'code');
                },
            ];
            $withCount = ['routeShifts'];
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
                'allowedToSendSpecialTripRequests',
                'allowedToSendDynamicTripRequests',
                'excludeRouteShiftPassengers',
                'excludeTripPassengers',
                'tenantContractId',
            ]);
            $perPage = request()->get('per_page', 10);
            $data = $this->userService->getAllTenantUsers((int) $tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new UserCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function getUserRoutShifts($userId)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $data = $this->userService->findUser((int) $userId);
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($data->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $with = [
                'tenantRoute' => function ($query) {
                    $query->select('id', 'type');
                },
                'tenant' => function ($query) {
                    $query->select('id', 'image');
                },
                'tenantContract' => function ($query) {
                    $query->select('id', 'code');
                },
                'defaultDriver' => function ($query) {
                    $query->select('id', 'name', 'image');
                },
                'defaultVehicle' => function ($query) {
                    $query->select('id', 'base_image', 'vehicle_brand_id', 'vehicle_model_id', 'vehicle_model_type_id', 'year', 'plate_number')
                        ->with([
                            'vehicleBrand' => function ($q) {
                                $q->select('id');
                            },
                            'vehicleModel' => function ($q) {
                                $q->select('id');
                            },
                            'vehicleModelType' => function ($q) {
                                $q->select('id');
                            },
                        ]);
                },
                'startPoint',
                'endPoint',
            ];
            $withCount = [];
            $selected = [
                'route_shifts.id',
                'route_shifts.direction',
                'route_shifts.code',
                'route_shifts.tenant_route_id',
                'route_shifts.tenant_id',
                'route_shifts.tenant_contract_id',
                'route_shifts.status',
                'route_shifts.max_capacity',
                'route_shifts.default_driver_id',
                'route_shifts.default_vehicle_id',
                'route_shifts.created_at',
                'route_shifts.updated_at',
            ];
            $filters = request()->all();
            $perPage = request()->get('per_page', 10);
            $data = $this->userService->getUserRoutShifts((int) $userId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new BaseRouteShiftCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function store(StoreUserRequest $request)
    {
        try {
            $data = $request->validated();
            $data['tenant_id'] = auth($this->guard)->user()->tenant_id;
            $created = $this->userService->create($data);

            if ($created) {
                return $this->messageResponse(
                    __('user::app.users.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('user::app.users.created-failed'),
                false,
                400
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
     * Show the specified resource.
     */
    public function show($id)
    {
        try {
            $with = [
                'parents',
                'tenant',
                'tenantContract' => function ($query) {
                    $query->select('id', 'code');
                },
                'tenantContract.branches',
                'tenantContract.transportationContractVehicleTypes.vehicleModel.brand',
                'tenantContract.specialContractVehicleTypes.vehicleModel.brand',
                'tenantContract.dynamicContractVehicleTypes.vehicleModel.brand',
                'tenantContract.additionalRequests.translations',
            ];
            $withCount = ['routineTrips', 'tripRequests', 'routeShifts'];
            $selected = [];
            $tenantId = auth($this->guard)->user()->tenant_id;
            $data = $this->userService->findUser($id, $with, $selected, withCount: $withCount);
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($data->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            return $this->successResponse(new UserResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show the specified resource.
     */
    public function showProfile($id)
    {
        try {
            $with = [
                'parents',
                'children',
                'tenant',
                'tenantContract' => function ($query) {
                    $query->select('id', 'code');
                },
                'tenantContract.branches',
                'tenantContract.transportationContractVehicleTypes.vehicleModel.brand',
                'tenantContract.specialContractVehicleTypes.vehicleModel.brand',
                'tenantContract.dynamicContractVehicleTypes.vehicleModel.brand',
                'tenantContract.additionalRequests.translations',
            ];
            $withCount = [];
            $selected = [];
            $user = $this->userService->findUser($id, $with, $selected, $withCount);
            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }
            $data = new UserResource($user);

            return $this->successResponse($data);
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
    public function getUserParents($id)
    {
        try {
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
                'allowedToSendSpecialTripRequests',
                'allowedToSendDynamicTripRequests',
            ]);
            $filters['tenantId'] = auth($this->guard)->user()->tenant_id;
            $perPage = request()->get('per_page', 10);
            $parents = $this->userService->getUserParents($id, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            if (! $parents) {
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
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Get user's children
     */
    public function getUserChildren($id)
    {
        try {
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
                'sortBy',
                'sortDirection',
                'allowedToSendSpecialTripRequests',
                'allowedToSendDynamicTripRequests',
            ]);
            $filters['tenantId'] = auth($this->guard)->user()->tenant_id;
            $perPage = request()->get('per_page', 10);
            $sortBy = $filters['sortBy'] ?? 'created_at';
            $sortDirection = $filters['sortDirection'] ?? 'desc';
            $children = $this->userService->getUserChildren($id, $filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount);

            if (! $children) {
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
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource.
     */
    public function update(UpdateUserRequest $request, $id)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $user = $this->userService->find($id);

            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            // Check if user belongs to the tenant
            if ($user->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $data = $request->validated();

            $updated = $this->userService->update($data, $id);

            if ($updated) {
                return $this->messageResponse(
                    __('user::app.users.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('user::app.users.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Toggle user status.
     */
    public function toggleStatus($id)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $user = $this->userService->find($id);

            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            // Check if user belongs to the tenant
            if ($user->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $data = $this->userService->toggleUserStatus($id);

            return $this->successResponse(new UserResource($data), 'User Updated Successfully');
        } catch (Exception $e) {
            if ($e->getMessage() === 'not-found') {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            } else {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('app.something-went-wrong'),
                    500
                );
            }
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $user = $this->userService->find($id);

            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            // Check if user belongs to the tenant
            if ($user->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $deleted = $this->userService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('user::app.users.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('user::app.users.deleted-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Export users to Excel file and download directly.
     */
    public function exportUsers()
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $filters = request()->all();

            // Force filter by tenant_id
            $filters['tenantId'] = $tenantId;

            $result = $this->userService->exportUsers(
                $filters,
                1000
            );

            // If result is an array, it means there was an error
            if (is_array($result)) {
                if (! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400
                    );
                }

                return $this->successResponse(
                    $result['data'],
                    $result['message']
                );
            }

            // If result is not an array, it's the file download response
            return $result;
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Import users from Excel file.
     */
    public function importUsers(ImportUsersRequest $request)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;

            // Pass tenant_id to the import service
            $result = $this->userService->importUsers(
                $request->getFile(),
                $request->getChunkSize(),
                $tenantId,
                $request->getOverride()
            );

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    400
                );
            }

            return $this->successResponse(
                $result['data'],
                $result['message']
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
     * Validate user import without persisting (dry-run).
     */
    public function validateImportUsers(ImportUsersRequest $request)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;

            $result = $this->userService->validateImportUsers(
                $request->getFile(),
                $request->getChunkSize(),
                $tenantId,
                $request->getOverride()
            );

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    400
                );
            }

            return $this->successResponse(
                $result['data'],
                $result['message']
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
     * Assign an existing parent to a child user
     */
    public function assignParent(AssignParentRequest $request)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $data = $request->validated();

            // Verify both users belong to this tenant
            $child = $this->userService->find($data['child_id']);
            $parent = $this->userService->find($data['parent_id']);

            if (! $child || ! $parent) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($child->tenant_id !== $tenantId || $parent->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $result = $this->userService->assignParent($data['child_id'], $data['parent_id']);

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    $result['status']
                );
            }

            return $this->messageResponse(
                $result['message'],
                true,
                $result['status']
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
     * Create a new parent user and assign to child
     */
    public function createAndAssignParent(StoreParentRequest $request, $childId)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;

            // Verify child belongs to this tenant
            $child = $this->userService->find($childId);

            if (! $child) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($child->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $parentData = $request->validated();
            $result = $this->userService->createAndAssignParent($parentData, $childId);

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    $result['status']
                );
            }

            return $this->successResponse(
                $result['data'] ?? [],
                $result['message'],
                $result['status']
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
     * Assign an existing child to a parent user
     */
    public function assignChild(AssignChildRequest $request)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $data = $request->validated();

            // Verify both users belong to this tenant
            $parent = $this->userService->find($data['parent_id']);
            $child = $this->userService->find($data['child_id']);

            if (! $parent || ! $child) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($parent->tenant_id !== $tenantId || $child->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $result = $this->userService->assignChild($data['parent_id'], $data['child_id']);

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    $result['status']
                );
            }

            return $this->messageResponse(
                $result['message'],
                true,
                $result['status']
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
     * Create a new child user and assign to parent
     */
    public function createAndAssignChild(StoreParentRequest $request, $parentId)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;

            // Verify parent belongs to this tenant
            $parent = $this->userService->find($parentId);

            if (! $parent) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($parent->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $childData = $request->validated();
            $result = $this->userService->createAndAssignChild($childData, (int) $parentId);

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    $result['status']
                );
            }

            return $this->successResponse(
                $result['data'] ?? [],
                $result['message'],
                $result['status']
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
     * Remove parent-child relationship
     */
    public function removeParent($childId, $parentId)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;

            // Verify both users belong to this tenant
            $child = $this->userService->find($childId);
            $parent = $this->userService->find($parentId);

            if (! $child || ! $parent) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($child->tenant_id !== $tenantId || $parent->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $result = $this->userService->removeParent($childId, $parentId);

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    $result['status']
                );
            }

            return $this->messageResponse(
                $result['message'],
                true,
                $result['status']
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
     * Remove child-parent relationship
     */
    public function removeChild($parentId, $childId)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;

            // Verify both users belong to this tenant
            $child = $this->userService->find($childId);
            $parent = $this->userService->find($parentId);

            if (! $child || ! $parent) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            if ($child->tenant_id !== $tenantId || $parent->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
                );
            }

            $result = $this->userService->removeChild((int) $parentId, (int) $childId);

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    $result['status']
                );
            }

            return $this->messageResponse(
                $result['message'],
                true,
                $result['status']
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
