<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Http\Requests\Tenant\Tenant\UpdateTenantRequest;
use Modules\Tenant\App\Http\Requests\Tenant\WorkingHours\UpdateWorkingHoursRequest;
use Modules\Tenant\App\resources\Tenant\Tenant\TenantResource;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\UpdateTenantOwnerRequest;

class TenantController extends BaseController
{
    protected $_config;

    protected $guard;

    /**
     * Constructor for TenantController
     *
     * @param  TenantServiceInterface  $tenantService  Service for handling tenant operations
     */
    public function __construct(
        protected TenantServiceInterface $tenantService,
        private readonly TenantContextInterface $tenantContext,
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:my-tenant-management.show'])->only(['show', 'suspensionState']);
        $this->middleware(['tenantPermission:my-tenant-management.update'])->only(['update']);
        $this->middleware(['tenantPermission:my-tenant-management.update-working-hours'])->only(['updateWorkingHours']);
        $this->middleware(['tenantPermission:my-tenant-management.update-owners'])->only(['updateOwners']);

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
        return TenantResource::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'code',
            'type',
            'is_active',
            'email',
            'phone',
        ];
    }

    protected function indexWith(): array
    {
        return [];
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
        return ['users'];
    }

    protected function updatedMessage(): string
    {
        return __('tenant::app.tenant.tenants.updated-successfully');
    }

    /**
     * Show the acting tenant's own record.
     *
     * tenant_id is resolved from guard context — never from the request body.
     */
    public function show(): JsonResponse
    {
        try {
            $data = $this->tenantService->findOneById(
                $this->tenantId(),
                $this->showWith(),
                $this->showSelected(),
                withCount: $this->showWithCount(),
            );
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantResource($data));
        } catch (\Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Update the acting tenant's own record.
     */
    public function update(UpdateTenantRequest $request): JsonResponse
    {
        try {
            $this->tenantService->updateOne($request->validated(), $this->tenantId());

            return $this->messageResponse(
                __('tenant::app.tenant.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Update the working hours of the acting tenant.
     */
    public function updateWorkingHours(UpdateWorkingHoursRequest $request): JsonResponse
    {
        try {
            $updated = $this->tenantService->updateWorkingHours($this->tenantId(), $request->validated());
            if (! $updated) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->messageResponse(
                __('tenant::app.tenant.tenants.updated-successfully'),
                true,
                200
            );
        } catch (ValidationException $e) {
            return $this->errorResponse(
                $e->errors(),
                __('basemodule::app.validation-error-message'),
                422
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Update the owners of the acting tenant.
     */
    public function updateOwners(UpdateTenantOwnerRequest $request): JsonResponse
    {
        try {
            $this->tenantService->updateOwners($this->tenantId(), $request->validated());

            return $this->messageResponse(
                __('tenant::app.tenant.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function suspensionState(): JsonResponse
    {
        $tenant = $this->tenantContext->tenant();

        if ($tenant === null) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }

        return $this->successResponse([
            'status' => (int) $tenant->is_active === 1 ? 'active' : 'suspended',
            'reason' => (int) $tenant->is_active === 1
                ? null
                : 'The tenant account is inactive or suspended by platform administration.',
            'remediation' => (int) $tenant->is_active === 1
                ? null
                : 'Review billing and subscription status, then use the reactivation workflow.',
        ]);
    }

    private function tenantId(): int
    {
        return (int) $this->tenantContext->id();
    }
}
