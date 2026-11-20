<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\resources\User\Tenant\TenantCollection;
use Modules\Tenant\App\resources\User\Tenant\TenantResource;

class TenantController extends BaseController
{
    protected $_config;

    protected $guard;

    /**
     * Constructor for TenantController
     *
     * @param  TenantServiceInterface  $tenantService  Service for handling Tenant operations
     */
    public function __construct(protected TenantServiceInterface $tenantService)
    {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
    }

    protected function getService(): TenantServiceInterface
    {
        return $this->tenantService;
    }

    protected function resourceClass(): string
    {
        return TenantResource::class;
    }

    protected function collectionClass(): string
    {
        return TenantCollection::class;
    }

    protected function indexWith(): array
    {
        return ['owners', 'workingDays.slots', 'dayOff'];
    }

    protected function indexWithCount(): array
    {
        return [];
    }

    protected function indexSelected(): array
    {
        return [];
    }

    protected function showWith(): array
    {
        return ['owners', 'workingDays.slots', 'dayOff'];
    }

    protected function showSelected(): array
    {
        return [];
    }

    protected function showWithCount(): array
    {
        return [];
    }

    protected function indexFilters(Request $request): array
    {
        // 'status' removed — tenants has is_active, no status column.
        return $request->only(['search', 'type', 'isActive']);
    }

    /**
     * Display a listing of Tenants.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * Show details of a specific Tenant.
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $data = $this->tenantService->findOneById((int) $id, $this->showWith(), $this->showSelected(), withCount: $this->showWithCount());
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantResource($data));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
