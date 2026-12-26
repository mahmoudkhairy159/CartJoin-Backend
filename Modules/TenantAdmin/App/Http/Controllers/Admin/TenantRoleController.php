<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantRole\StoreTenantRoleRequest;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantRole\UpdateTenantRoleRequest;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\BaseTenantRoleResource;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\TenantRoleCollection;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\TenantRoleResource;

class TenantRoleController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected TenantRoleServiceInterface $tenantRoleService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenant-roles.show'])->only(['index', 'show', 'getAllWithoutPagination']);
        $this->middleware(['permission:tenant-roles.create'])->only(['store']);
        $this->middleware(['permission:tenant-roles.update'])->only(['update']);
        $this->middleware(['permission:tenant-roles.destroy'])->only(['destroy']);
    }

    protected function getService(): TenantRoleServiceInterface
    {
        return $this->tenantRoleService;
    }

    protected function resourceClass(): string
    {
        return TenantRoleResource::class;
    }

    protected function collectionClass(): string
    {
        return TenantRoleCollection::class;
    }

    protected function indexWithCount(): array
    {
        return ['tenantAdmins'];
    }

    protected function showWithCount(): array
    {
        return ['tenantAdmins'];
    }

    protected function createdMessage(): string
    {
        return __('tenantadmin::app.admin.tenant-roles.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('tenantadmin::app.admin.tenant-roles.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('tenantadmin::app.admin.tenant-roles.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('basemodule::app.not-found');
    }

    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function getAllWithoutPagination(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'tenantId']);
            $with = [];
            $selected = [];
            $withCount = ['tenantAdmins'];
            $data = $this->tenantRoleService->getAll($filters, $with, $selected,
                perPage: \App\Support\AdminDropdown::perPageFromRequest(), withCount: $withCount);

            return $this->successResponse(BaseTenantRoleResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreTenantRoleRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateTenantRoleRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }
}
