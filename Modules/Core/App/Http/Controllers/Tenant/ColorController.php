<?php

namespace Modules\Core\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\ColorInterface;
use Modules\Core\App\resources\Tenant\Color\ColorResource;

class ColorController extends Controller
{
    use ApiResponseTrait;

    protected $_config;
    protected $guard;

    public function __construct(protected ColorInterface $colorService)
    {
        $this->guard = 'tenant-api';

        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:' . $this->guard);
    }

    /**
     * Display a listing of the colors.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $filters = $request->all();
            $colors = $this->colorService->index($filters);
            return $this->successResponse(ColorResource::collection($colors));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    
}