<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\resources\User\TenantBranch\TenantBranchCollection;
use Modules\Tenant\App\resources\User\TenantBranch\TenantBranchResource;

class TenantBranchController extends BaseController
{
    protected $_config;

    protected $guard;

    public function __construct(
        protected TenantBranchServiceInterface $branchService,
    ) {

        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
    }

    protected function getService(): TenantBranchServiceInterface
    {
        return $this->branchService;
    }

    protected function resourceClass(): string
    {
        return TenantBranchResource::class;
    }

    protected function collectionClass(): string
    {
        return TenantBranchCollection::class;
    }

    protected function indexWith(): array
    {
        return ['tenant', 'address'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'address'];
    }

    protected function indexWithCount(): array
    {
        return ['tenant'];
    }
    protected function indexSelected(): array
    {
        return ['id', 'tenant_id'];
    }
    protected function showWithCount(): array
    {
        return ['tenant'];
    }
    protected function showSelected(): array
    {
        return ['id', 'tenant_id'];
    }
    

    protected function indexFilters(Request $request): array
    {
        return $request->only([
            'search',
            'tenantId',
            'tenant_id',
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * Show the specified resource.
     */
    public function show($id): JsonResponse
    {
        try {
            $data = $this->branchService->findOneById($id, $this->showWith(), $this->showSelected(), withCount: $this->showWithCount());
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantBranchResource($data));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Display branches scoped to a single tenant (storefront browsing).
     */
    public function getByTenantId(Request $request, $tenantId)
    {
        try {
            $with = $this->indexWith();
            $withCount = $this->indexWithCount();
            $selected = $this->indexSelected();
            $filters = $this->indexFilters($request);
            $perPage = $request->get('per_page', 10);
            $data = $this->branchService->getByTenantId($tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new TenantBranchCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }
}
