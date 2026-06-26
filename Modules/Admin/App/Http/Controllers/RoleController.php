<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\RoleServiceInterface;
use Modules\Admin\App\Http\Requests\Role\StoreRoleRequest;
use Modules\Admin\App\Http\Requests\Role\UpdateRoleRequest;
use Modules\Admin\App\resources\Role\BaseRoleResource;
use Modules\Admin\App\resources\Role\RoleCollection;
use Modules\Admin\App\resources\Role\RoleDropdownCollection;
use Modules\Admin\App\resources\Role\RoleResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;

class RoleController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected RoleServiceInterface $roleService
    ) {
        $this->guard = 'admin-api';
        
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:roles.show'])->only(['index', 'show']);
        $this->middleware(['permission:roles.create'])->only(['store']);
        $this->middleware(['permission:roles.update'])->only(['update']);
        $this->middleware(['permission:roles.destroy'])->only(['destroy']);
    }

    /**
     * {@inheritdoc}
     */
    protected function getService(): RoleServiceInterface
    {
        return $this->roleService;
    }

    /**
     * {@inheritdoc}
     */
    protected function resourceClass(): string
    {
        return RoleResource::class;
    }

    /**
     * {@inheritdoc}
     */
    protected function collectionClass(): string
    {
        return RoleCollection::class;
    }

    protected function indexWith(): array
    {
        return [];
    }

    protected function showWith(): array
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    protected function indexWithCount(): array
    {
        return ['admins'];
    }

    /**
     * {@inheritdoc}
     */
    protected function showWithCount(): array
    {
        return ['admins'];
    }

    /**
     * {@inheritdoc}
     */
    protected function createdMessage(): string
    {
        return __('admin::app.roles.created-successfully');
    }

    /**
     * {@inheritdoc}
     */
    protected function updatedMessage(): string
    {
        return __('admin::app.roles.updated-successfully');
    }

    /**
     * {@inheritdoc}
     */
    protected function deletedMessage(): string
    {
        return __('admin::app.roles.deleted-successfully');
    }

    /**
     * {@inheritdoc}
     */
    protected function notFoundMessage(): string
    {
        return __('admin::app.roles.not-found');
    }

    /**
     * Display a paginated listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * Return a lightweight paginated dropdown list of roles.
     */
    public function listDropdown()
    {
        try {
            $filters = request()->all();
            $with = [];
            $selected = ['id'];
            $withCount = [];
            $data = $this->roleService->getAll($filters, $with, $selected, withCount: $withCount, perPage: AdminDropdown::perPageFromRequestDefault(10));

            return $this->successResponse(new RoleDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Return all roles without pagination.
     */
    public function getAllWithoutPagination()
    {
        try {
            $filters = request()->all();
            $with = [];
            $selected = [];
            $withCount = ['admins'];
            $data = $this->roleService->getAllWithoutPagination($filters, $with, $selected, withCount: $withCount);

            return $this->successResponse(BaseRoleResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreRoleRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    /**
     * Show the specified resource.
     */
    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateRoleRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        // The super admin role (id = 1) cannot be deleted.
        if ($id == 1) {
            return $this->messageResponse(
                __('admin::app.roles.cannot-delete-super-admin'),
                false,
                400
            );
        }

        return $this->handleDestroy($id);
    }
}
