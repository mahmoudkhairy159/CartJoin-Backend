<?php

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;

class PermissionsController extends Controller
{
    use ApiResponseTrait;

    protected $_config;

    protected $guard;

    public function __construct()
    {

        $this->guard = 'tenant-api';

        request()->merge(['token' => 'true']);

        Auth::setDefaultDriver($this->guard);

        $this->middleware(
            ['auth:'.$this->guard]
        );

        $this->_config = request('_config');
    }

    public function index()
    {
        try {
            return $this->successResponse(core()->getTenantACL(), '', 200);
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
