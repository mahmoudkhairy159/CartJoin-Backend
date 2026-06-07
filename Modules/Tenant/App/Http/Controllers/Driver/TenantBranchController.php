<?php

namespace Modules\Tenant\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\resources\Driver\TenantBranch\BaseTenantBranch\BaseTenantBranchCollection;
use Modules\Tenant\App\resources\Driver\TenantBranch\TenantBranchResource;

class TenantBranchController extends Controller
{
    use ApiResponseTrait;

    protected $branchService;
    protected $_config;
    protected $guard;
    protected $tenant_id;
    protected $with = ['tenant'];

    /**
     * Constructor for TenantBranchController
     *
     * @param TenantBranchServiceInterface $branchService Service for handling tenant branch operations
     */
    public function __construct(TenantBranchServiceInterface $branchService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->branchService = $branchService;
        // permissions
        $this->middleware('auth:' . $this->guard);
    }

    /**
     * Display a listing of tenant branches
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of tenant branches
     * @throws \Exception When something goes wrong retrieving the branches
     */
    public function index()
    {
        try {
            $with = ['createdBy', 'updatedBy'];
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
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show details of a specific tenant branch
     *
     * @param string $id The ID of the branch
     * @return \Illuminate\Http\JsonResponse Returns branch resource
     * @throws ModelNotFoundException When branch not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $with = ['createdBy', 'updatedBy'];
            $selected = [];
            $withCount = [];
            $data = $this->branchService->find($id, $with, $selected, $withCount);
            if (! $data) {
                return $this->errorResponse(
                    [__('app.not-found')],
                    __('app.not-found'),
                    404
                );
            }
            return $this->successResponse(new TenantBranchResource($data));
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
     * Display a listing of tenant branches
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of tenant branches
     * @throws \Exception When something goes wrong retrieving the branches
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
                __('app.something-went-wrong'),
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
