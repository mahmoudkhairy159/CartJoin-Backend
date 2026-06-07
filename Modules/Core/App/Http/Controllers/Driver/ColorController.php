<?php

namespace Modules\Core\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\ColorInterface;
use Modules\Core\App\resources\Driver\Color\ColorResource;

class ColorController extends Controller
{
    use ApiResponseTrait;

    protected $_config;
    protected $guard;

    public function __construct(protected ColorInterface $colorService)
    {
        $this->guard = 'driver-api';

        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');

        // Apply middleware for authentication and permissions
        $this->middleware('auth:' . $this->guard);
        $this->middleware(['tenantPermission:colors.show'])->only(['index']);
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
            $colors = $this->colorService->index(request()->all());

            return $this->successResponse(
                ColorResource::collection($colors),
                __('app.retrieved-successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
