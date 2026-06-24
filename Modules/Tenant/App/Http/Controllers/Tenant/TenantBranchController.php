<?php

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\StoreTenantBranchRequest;
use Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\UpdateTenantBranchRequest;
use Modules\Tenant\App\resources\Tenant\TenantBranch\BaseTenantBranch\BaseTenantBranchCollection;
use Modules\Tenant\App\resources\Tenant\TenantBranch\TenantBranchResource;

class TenantBranchController extends Controller
{
    use ApiResponseTrait;

    protected $branchService;

    protected $_config;

    protected $guard;

    protected $tenantID;

    /**
     * Constructor for TenantBranchController
     *
     * @param  TenantBranchServiceInterface  $branchService  Service for handling tenant branch operations
     */
    public function __construct(TenantBranchServiceInterface $branchService)
    {
        $this->guard = 'tenant-api';
        $this->tenantID = Auth::guard('tenant-api')->user()?->tenant_id;

        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->branchService = $branchService;
        request()->merge(['tenant_id' => $this->tenantID]);
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:my-tenant-management.show'])->only(['index', 'getByTenantId', 'show']);
        $this->middleware(['tenantPermission:my-tenant-management.store'])->only(['store']);
        $this->middleware(['tenantPermission:my-tenant-management.update'])->only(['update']);
        $this->middleware(['tenantPermission:my-tenant-management.destroy'])->only(['destroy']);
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
            request()->merge(['tenantId' => $this->tenantID]);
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
                    __('tenant::app.tenant.tenant_branches.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.tenant.tenant_branches.created-successfully'),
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
            $with = ['createdBy', 'updatedBy'];
            $data = $this->branchService->find($id, $with);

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
                    __('tenant::app.tenant.tenant_branches.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.tenant.tenant_branches.updated-successfully'),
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
                    __('tenant::app.tenant.tenant_branches.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.tenant.tenant_branches.deleted-successfully'),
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
}
