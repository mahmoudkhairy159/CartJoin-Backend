<?php

namespace Modules\Tenant\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Http\Requests\Admin\TenantBranch\StoreTenantBranchRequest;
use Modules\Tenant\App\Http\Requests\Admin\TenantBranch\UpdateTenantBranchRequest;
use Modules\Tenant\App\resources\Admin\TenantBranch\BaseTenantBranch\BaseTenantBranchCollection;
use Modules\Tenant\App\resources\Admin\TenantBranch\BaseTenantBranch\BaseTenantBranchDropdownCollection;
use Modules\Tenant\App\resources\Admin\TenantBranch\BaseTenantBranch\BaseTenantBranchDropdownResource;
use Modules\Tenant\App\resources\Admin\TenantBranch\TenantBranchResource;

class TenantBranchController extends Controller
{
    use ApiResponseTrait;

    protected $branchService;

    protected $_config;

    protected $guard;

    /**
     * Constructor for TenantBranchController
     *
     * @param  TenantBranchServiceInterface  $branchService  Service for handling tenant branch operations
     */
    public function __construct(TenantBranchServiceInterface $branchService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->branchService = $branchService;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenants.show'])->only(['index', 'getByTenantId', 'show']);
        $this->middleware(['permission:tenants.create'])->only(['store']);
        $this->middleware(['permission:tenants.update'])->only(['update']);
        $this->middleware(['permission:tenants.destroy'])->only(['destroy']);
    }

    /**
     * Display a listing of tenant branches
     *
     * @return JsonResponse Returns paginated collection of tenant branches
     *
     * @throws Exception When something goes wrong retrieving the branches
     */
    public function index()
    {
        try {
            $with = ['tenant', 'createdBy', 'updatedBy'];
            $selected = [];
            $sortBy = $this->sortBy();
            $sortDirection = $this->sortDirection();
            $perPage = $this->perPage();
            $withCount = [];
            $data = $this->branchService->list(request()->all(), $with, $selected, $sortBy, $sortDirection, $perPage, $withCount);

            return $this->successResponse(new BaseTenantBranchCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown()
    {
        try {
            $with = [];
            $selected = ['id', 'tenant_id'];
            $sortBy = $this->sortBy();
            $sortDirection = $this->sortDirection();
            $withCount = [];
            $data = $this->branchService->list(request()->all(), $with, $selected, $sortBy, $sortDirection, $this->perPage(), $withCount);

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new BaseTenantBranchDropdownCollection($data));
            }

            return $this->successResponse(BaseTenantBranchDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Display a listing of tenant branches
     *
     * @return JsonResponse Returns paginated collection of tenant branches
     *
     * @throws Exception When something goes wrong retrieving the branches
     */
    public function getByTenantId($tenantId)
    {
        try {
            $with = ['createdBy', 'updatedBy'];
            $selected = [];
            $sortBy = $this->sortBy();
            $sortDirection = $this->sortDirection();
            $perPage = $this->perPage();
            $withCount = [];
            $data = $this->branchService->getByTenantId($tenantId, request()->all(), $with, $selected, $sortBy, $sortDirection, $perPage, $withCount);

            return $this->successResponse(new BaseTenantBranchCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created tenant branch
     *
     * @param  StoreTenantBranchRequest  $request  The validated request data
     * @return JsonResponse Returns success/error message
     *
     * @throws Exception When creation fails
     */
    public function store(StoreTenantBranchRequest $request)
    {
        try {
            $data = $request->validated();
            $created = $this->branchService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenant_branches.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenant_branches.created-successfully'),
                true,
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

    /**
     * Show details of a specific tenant branch
     *
     * @param  string  $id  The ID of the branch
     * @return JsonResponse Returns branch resource
     *
     * @throws ModelNotFoundException When branch not found
     * @throws Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $with = ['tenant', 'createdBy', 'updatedBy'];
            $data = $this->branchService->find($id, $with);
            if (! $data) {
                return $this->errorResponse(
                    [__('basemodule::app.not-found')],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantBranchResource($data));
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update a specific tenant branch
     *
     * @param  UpdateTenantBranchRequest  $request  The validated request data
     * @param  string  $id  The ID of the branch to update
     * @return JsonResponse Returns success/error message
     *
     * @throws Exception When update fails
     */
    public function update(UpdateTenantBranchRequest $request, $id)
    {
        try {
            $data = $request->validated();

            $updated = $this->branchService->update($id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenant_branches.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenant_branches.updated-successfully'),
                true,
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
     * Soft delete a specific tenant branch
     *
     * @param  string  $id  The ID of the branch to delete
     * @return JsonResponse Returns success/error message
     *
     * @throws Exception When deletion fails
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->branchService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenant_branches.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenant_branches.deleted-successfully'),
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

    public function exportTenantBranches()
    {
        try {
            $result = $this->branchService->exportTenantBranches(
                request()->all(),
                1000
            );

            return $this->handleExportResult($result);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    private function perPage(): int
    {
        return 15;
    }

    private function sortBy(): string
    {
        return 'created_at';
    }

    private function sortDirection(): string
    {
        return 'desc';
    }

    private function handleExportResult($result)
    {
        if (! is_array($result)) {
            return $result;
        }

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
}
