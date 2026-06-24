<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Types\CacheKeysType;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\resources\Admin\Dashboard\DashboardResource;


class DashboardController extends Controller
{
    use ApiResponseTrait;


    protected $_config;
    protected string $guard;

    public function __construct(

    ) {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:' . $this->guard);
    }

    /**
     * Get dashboard statistics and metrics
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        try {
            // Get current locale
            $locale = app()->getLocale();

            // Cache the entire dashboard response for 10 minutes based on locale
            $data = Cache::remember(
                CacheKeysType::dashboardAdminCacheKey($locale),
                now()->addMinutes(10),
                function () {
                    return $this->getDashboardData();
                }
            );

            return $this->successResponse(new DashboardResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Get all dashboard data
     *
     * @return array
     */
    protected function getDashboardData(): array
    {
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfYear = $now->copy()->startOfYear();





        return [

        ];
    }



}
