<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Types\CacheKeysType;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Modules\Core\App\resources\Tenant\Dashboard\DashboardResource;
use Modules\User\App\Repositories\UserRepository;

class DashboardController extends Controller
{
    use ApiResponseTrait;

    protected UserRepository $userRepository;

    protected $_config;
    protected string $guard;

    public function __construct(
        UserRepository $userRepository,
    ) {
        $this->guard = 'tenant-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userRepository = $userRepository;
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
            // Get current locale and tenant ID
            $locale = app()->getLocale();
            $tenantId = auth($this->guard)->user()->tenant_id;

            // Cache the entire dashboard response for 10 minutes based on locale and tenant ID
            $data = Cache::remember(
                CacheKeysType::dashboardTenantCacheKey($locale, $tenantId),
                now()->addMinutes(10),
                function () use ($tenantId) {
                    return $this->getDashboardData($tenantId);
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
     * Get all dashboard data for a specific tenant
     *
     * @param int $tenantId
     * @return array
     */
    protected function getDashboardData(int $tenantId): array
    {
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfYear = $now->copy()->startOfYear();

        // Get total counts using optimized queries
        $totalUsers = $this->userRepository->where('tenant_id', $tenantId)->count();

        // Get new records added this month
        $newUsersThisMonth = $this->userRepository->where('tenant_id', $tenantId)->where('created_at', '>=', $startOfMonth)->count();



        return [
            'total_users' => $totalUsers,
            'new_user_added_this_month' => $newUsersThisMonth,
        ];
    }


}
