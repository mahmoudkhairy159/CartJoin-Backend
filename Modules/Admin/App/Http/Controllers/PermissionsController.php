<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\PermissionServiceInterface;

class PermissionsController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;
    protected array $_config;

    public function __construct(
        protected PermissionServiceInterface $permissionService
    ) {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware(['auth:' . $this->guard]);
    }

    /**
     * Get all permissions
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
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
