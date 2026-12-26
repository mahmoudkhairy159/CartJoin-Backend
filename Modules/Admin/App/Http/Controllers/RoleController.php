<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\RoleServiceInterface;
use Modules\Admin\App\Exceptions\AdminPrivilegeDeniedException;
use Modules\Admin\App\Exceptions\CannotDeleteSuperAdminRoleException;
use Modules\Admin\App\Exceptions\RoleInUseException;
use Modules\Admin\App\Http\Requests\Admin\ListRolesRequest;
use Modules\Admin\App\Http\Requests\Role\StoreRoleRequest;
use Modules\Admin\App\Http\Requests\Role\UpdateRoleRequest;
use Modules\Admin\App\resources\Role\BaseRoleResource;
use Modules\Admin\App\resources\Role\RoleCollection;
use Modules\Admin\App\resources\Role\RoleDropdownCollection;
use Modules\Admin\App\resources\Role\RoleResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;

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
        return ['translations'];
    }

    protected function showWith(): array
    {
        return ['translations'];
    }

    /**
     * {@inheritdoc}
     */
    protected function indexWithCount(): array
    {
        return ['admins'];
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'name',
            'permission_type',
            'admins_count',
        ];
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
    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * Return a lightweight paginated dropdown list of roles.
     */
    public function listDropdown(ListRolesRequest $request)
    {
        try {
            $filters = $request->filters();
            $with = ['translations:id,role_id,locale,name'];
            $selected = ['id'];
            $withCount = [];
            $data = $this->roleService->getAll($filters, $with, $selected, withCount: $withCount, perPage: ApiPagination::limit($request->validated('per_page'), 10));

            return $this->successResponse(new RoleDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Return a page of matching roles for role selection.
     */
    public function getAllWithoutPagination(ListRolesRequest $request)
    {
        try {
            $filters = $request->filters();
            $with = [];
            $selected = [];
            $withCount = ['admins'];
            $data = $this->roleService->getAll($filters, $with, $selected,
                perPage: ApiPagination::limit($request->validated('per_page'), 20), withCount: $withCount);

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
        try {
            $this->roleService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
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
        try {
            $this->roleService->updateOne($request->validated(), $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * REQ-025-007: the super-admin delete-protection guard now lives in
     * RoleService::deleteOne() (referencing Role::SUPER_ADMIN_ID), throwing
     * CannotDeleteSuperAdminRoleException. We catch that specific type here
     * — not a numeric exception code — and map it to the same message/status
     * envelope the inline Controller check produced before, so the
     * consumer-visible response is unchanged.
     *
     * DATA-001: RoleService also throws RoleInUseException when the role still
     * has administrators assigned, mapping to a 400 that carries the
     * assignment count. Anything else falls through to the same not-found
     * handling BaseController::handleDestroy() would use.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $this->roleService->deleteOne($id);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (CannotDeleteSuperAdminRoleException $e) {
            return $this->messageResponse($e->getMessage(), false, 400);
        } catch (RoleInUseException $e) {
            return $this->messageResponse($e->getMessage(), false, 400);
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
