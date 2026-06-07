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
use Illuminate\Support\Facades\DB;
use Modules\Core\App\resources\Tenant\Dashboard\DashboardResource;
use Modules\User\App\Repositories\UserRepository;
use Modules\TenantRoute\App\Repositories\RouteShiftRepository;
use Modules\TenantRoute\App\Repositories\TenantRouteRepository;
use Modules\Trip\App\Repositories\TripRepository;
use Modules\Trip\App\Repositories\TripRequestRepository;

class DashboardController extends Controller
{
    use ApiResponseTrait;

    protected UserRepository $userRepository;
    protected TripRequestRepository $tripRequestRepository;
    protected TripRepository $tripRepository;
    protected RouteShiftRepository $routeShiftRepository;
    protected TenantRouteRepository $tenantRouteRepository;

    protected $_config;
    protected string $guard;

    public function __construct(
        UserRepository $userRepository,
        RouteShiftRepository $routeShiftRepository,
        TenantRouteRepository $tenantRouteRepository,
        TripRequestRepository $tripRequestRepository,
        TripRepository $tripRepository,
    ) {
        $this->guard = 'tenant-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userRepository = $userRepository;
        $this->routeShiftRepository = $routeShiftRepository;
        $this->tenantRouteRepository = $tenantRouteRepository;
        $this->tripRequestRepository = $tripRequestRepository;
        $this->tripRepository = $tripRepository;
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
                __('app.something-went-wrong'),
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
        $totalRouteShifts = $this->routeShiftRepository->where('tenant_id', $tenantId)->count();
        $totalTenantRoutes = $this->tenantRouteRepository->where('tenant_id', $tenantId)->count();
        $totalTripRequests = $this->tripRequestRepository->where('tenant_id', $tenantId)->count();
        $totalTrips = $this->tripRepository->where('tenant_id', $tenantId)->count();

        // Get new records added this month
        $newUsersThisMonth = $this->userRepository->where('tenant_id', $tenantId)->where('created_at', '>=', $startOfMonth)->count();
        $newRouteShiftsThisMonth = $this->routeShiftRepository->where('tenant_id', $tenantId)->where('created_at', '>=', $startOfMonth)->count();
        $newTenantRoutesThisMonth = $this->tenantRouteRepository->where('tenant_id', $tenantId)->where('created_at', '>=', $startOfMonth)->count();
        $newTripRequestsThisMonth = $this->tripRequestRepository->where('tenant_id', $tenantId)->where('created_at', '>=', $startOfMonth)->count();

        // Get top tenant routes by trip count (optimized with single query)
        $topTenantRoutes = $this->getTopTenantRoutesByTrips(3, $tenantId);

        // Get monthly trip statistics (last 12 months)
        $tripsStatisticsPerMonth = $this->getTripsStatisticsPerMonth($startOfYear, $tenantId);

        return [
            'total_users' => $totalUsers,
            'new_user_added_this_month' => $newUsersThisMonth,
            'total_route_shifts' => $totalRouteShifts,
            'new_route_shift_added_this_month' => $newRouteShiftsThisMonth,
            'total_tenant_routes' => $totalTenantRoutes,
            'new_tenant_routes_added_this_month' => $newTenantRoutesThisMonth,
            'total_trip_requests' => $totalTripRequests,
            'new_trip_requests' => $newTripRequestsThisMonth,
            'total_trips' => $totalTrips,
            'top_tenants_routes' => $topTenantRoutes,
            'trips_statistics_per_month' => $tripsStatisticsPerMonth,
        ];
    }

    /**
     * Get top tenant routes by trip count with optimized query
     *
     * @param int $limit
     * @param int $tenantId
     * @return array
     */
    protected function getTopTenantRoutesByTrips(int $limit = 3, int $tenantId): array
    {
        $locale = app()->getLocale();

        // Use a single optimized query with aggregation and locale fallback
        $topRoutes = DB::table('trips')
            ->select([
                'tenant_routes.id',
                'tenant_routes.code',
                DB::raw("COALESCE(
                    MAX(CASE WHEN tenant_route_translations.locale = '{$locale}' THEN tenant_route_translations.name END),
                    MAX(tenant_route_translations.name)
                ) as name"),
                DB::raw('COUNT(trips.id) as total_trips')
            ])
            ->join('tenant_routes', 'trips.tenant_route_id', '=', 'tenant_routes.id')
            ->leftJoin('tenant_route_translations', 'tenant_routes.id', '=', 'tenant_route_translations.tenant_route_id')
            ->where('trips.tenant_id', $tenantId)
            ->whereNotNull('trips.tenant_route_id')
            ->groupBy('tenant_routes.id', 'tenant_routes.code')
            ->orderByDesc('total_trips')
            ->limit($limit)
            ->get()
            ->map(function ($route) {
                return [
                    'id' => $route->id,
                    'code' => $route->code,
                    'name' => $route->name ?? 'N/A',
                    'total_trips' => (int) $route->total_trips,
                ];
            })
            ->toArray();

        return $topRoutes;
    }

    /**
     * Get monthly trip statistics for the current year
     *
     * @param Carbon $startOfYear
     * @return array
     */
    protected function getTripsStatisticsPerMonth(Carbon $startOfYear, int $tenantId): array
    {
        // Get monthly trip counts using optimized query
        $monthlyStats = DB::table('trips')
            ->select([
                DB::raw('YEAR(trip_date) as year'),
                DB::raw('MONTH(trip_date) as month'),
                DB::raw('COUNT(*) as count')
            ])
            ->where('tenant_id', $tenantId)
            ->where('trip_date', '>=', $startOfYear->format('Y-m-d'))
            ->groupBy('year', 'month')
            ->orderBy('year')
            ->orderBy('month')
            ->get()
            ->map(function ($stat) {

                return [
                    'year' => (int) $stat->year,
                    'month_number' => (int) $stat->month,
                    'count' => (int) $stat->count,
                ];
            })
            ->toArray();

        // Fill in missing months with zero counts
        $currentMonth = Carbon::now()->month;
        $currentYear = Carbon::now()->year;
        $filledStats = [];

        for ($month = 1; $month <= $currentMonth; $month++) {

            $existingStat = collect($monthlyStats)->first(function ($stat) use ($month, $currentYear) {
                return $stat['month_number'] === $month && $stat['year'] === $currentYear;
            });

            $filledStats[] = $existingStat ?? [
                'year' => $currentYear,
                'month_number' => $month,
                'count' => 0,
            ];
        }

        return $filledStats;
    }
}
