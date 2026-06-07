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
use Modules\Driver\App\Repositories\DriverRepository;
use Modules\Maintenance\App\Enums\Emergency\EmergencyStatus;
use Modules\Maintenance\App\Repositories\EmergencyRepository;
use Modules\Tenant\App\Repositories\TenantRepository;
use Modules\Trip\App\Repositories\TripRepository;
use Modules\Trip\App\Repositories\TripRequestRepository;
use Modules\Vehicle\App\Repositories\VehicleRepository;

class DashboardController extends Controller
{
    use ApiResponseTrait;

    protected DriverRepository $driverRepository;
    protected VehicleRepository $vehicleRepository;
    protected EmergencyRepository $emergencyRepository;
    protected TripRequestRepository $tripRequestRepository;
    protected TripRepository $tripRepository;
    protected TenantRepository $tenantRepository;

    protected $_config;
    protected string $guard;

    public function __construct(
        DriverRepository $driverRepository,
        VehicleRepository $vehicleRepository,
        EmergencyRepository $emergencyRepository,
        TripRequestRepository $tripRequestRepository,
        TripRepository $tripRepository,
        TenantRepository $tenantRepository
    ) {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->driverRepository = $driverRepository;
        $this->vehicleRepository = $vehicleRepository;
        $this->emergencyRepository = $emergencyRepository;
        $this->tripRequestRepository = $tripRequestRepository;
        $this->tripRepository = $tripRepository;
        $this->tenantRepository = $tenantRepository;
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
                __('app.something-went-wrong'),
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

        // Get total counts using optimized queries
        $totalDrivers = $this->driverRepository->count();
        $totalVehicles = $this->vehicleRepository->count();
        $totalEmergencies = $this->emergencyRepository->count();
        $totalTripRequests = $this->tripRequestRepository->count();
        $totalTrips = $this->tripRepository->count();

        // Get new records added this month
        $newDriversThisMonth = $this->driverRepository->where('created_at', '>=', $startOfMonth)->count();
        $newVehiclesThisMonth = $this->vehicleRepository->where('created_at', '>=', $startOfMonth)->count();
        $newTripRequestsThisMonth = $this->tripRequestRepository->where('created_at', '>=', $startOfMonth)->count();

        // Get live emergencies (not resolved)
        $liveEmergencies = $this->emergencyRepository->where('status', '!=', EmergencyStatus::RESOLVED->value)->count();

        // Get top tenants by trip count (optimized with single query)
        $topTenantsTrips = $this->getTopTenantsByTrips(3);

        // Get monthly trip statistics (last 12 months)
        $tripsStatisticsPerMonth = $this->getTripsStatisticsPerMonth($startOfYear);

        return [
            'total_drivers' => $totalDrivers,
            'new_driver_added_this_month' => $newDriversThisMonth,
            'total_vehicles' => $totalVehicles,
            'new_vehicle_added_this_month' => $newVehiclesThisMonth,
            'total_emergencies' => $totalEmergencies,
            'live_emergencies' => $liveEmergencies,
            'total_trip_requests' => $totalTripRequests,
            'new_trip_requests' => $newTripRequestsThisMonth,
            'total_trips' => $totalTrips,
            'top_tenants_trips' => $topTenantsTrips,
            'trips_statistics_per_month' => $tripsStatisticsPerMonth,
        ];
    }

    /**
     * Get top tenants by trip count with optimized query
     *
     * @param int $limit
     * @return array
     */
    protected function getTopTenantsByTrips(int $limit = 3): array
    {
        $locale = app()->getLocale();

        // Use a single optimized query with aggregation and locale fallback
        $topTenants = DB::table('trips')
            ->select([
                'tenants.id',
                DB::raw("COALESCE(
                    MAX(CASE WHEN tenant_translations.locale = '{$locale}' THEN tenant_translations.name END),
                    MAX(tenant_translations.name)
                ) as name"),
                DB::raw('COUNT(trips.id) as total_trips')
            ])
            ->join('tenants', 'trips.tenant_id', '=', 'tenants.id')
            ->leftJoin('tenant_translations', 'tenants.id', '=', 'tenant_translations.tenant_id')
            ->groupBy('tenants.id')
            ->orderByDesc('total_trips')
            ->limit($limit)
            ->get()
            ->map(function ($tenant) {
                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name ?? 'N/A',
                    'total_trips' => (int) $tenant->total_trips,
                ];
            })
            ->toArray();

        return $topTenants;
    }

    /**
     * Get monthly trip statistics for the current year
     *
     * @param Carbon $startOfYear
     * @return array
     */
    protected function getTripsStatisticsPerMonth(Carbon $startOfYear): array
    {
        // Get monthly trip counts using optimized query
        $monthlyStats = DB::table('trips')
            ->select([
                DB::raw('YEAR(trip_date) as year'),
                DB::raw('MONTH(trip_date) as month'),
                DB::raw('COUNT(*) as count')
            ])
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
