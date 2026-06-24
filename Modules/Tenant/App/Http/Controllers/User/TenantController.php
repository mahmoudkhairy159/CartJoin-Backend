<?php

namespace Modules\Tenant\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\resources\Api\Tenant\TenantCollection;
use Modules\Tenant\App\resources\Api\Tenant\TenantResource;

class TenantController extends Controller
{
    use ApiResponseTrait;

    protected $tenantService;

    protected $_config;

    protected $guard;

    /**
     * Constructor for TenantController
     *
     * @param  TenantServiceInterface  $tenantService  Service for handling Tenant operations
     */
    public function __construct(TenantServiceInterface $tenantService)
    {
        $this->guard = 'user-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tenantService = $tenantService;
        // permissions
        $this->middleware('auth:'.$this->guard);

    }

    /**
     * Display a listing of Tenants
     *
     * @return JsonResponse Returns paginated collection of Tenants
     *
     * @throws Exception When something goes wrong retrieving the Tenants
     */
    public function index()
    {
        try {
            $data = $this->tenantService->list(request()->all(), $this->tenantRelationships());

            return $this->successResponse(new TenantCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show details of a specific Tenant
     *
     * @param  string  $id  The ID of the Tenant
     * @return JsonResponse Returns Tenant resource
     *
     * @throws ModelNotFoundException When Tenant not found
     * @throws Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $data = $this->tenantService->find($id, $this->tenantRelationships());

            return $this->successResponse(new TenantResource($data));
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

    private function tenantRelationships(): array
    {
        return [
            'owners',
            'workingDays',
            'dayOff',
        ];
    }
}
