<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\TenantAdmin\App\Contracts\TenantPermissionServiceInterface;

class PermissionsController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected TenantPermissionServiceInterface $permissionService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware(['auth:'.$this->guard]);
    }

    public function index(): JsonResponse
    {
        try {
            $permissions = $this->permissionService->getAllPermissions();

            return $this->successResponse($permissions, '', 200);
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
