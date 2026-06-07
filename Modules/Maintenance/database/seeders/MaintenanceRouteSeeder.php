<?php

namespace Modules\Maintenance\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Driver\App\Models\Driver;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRejectReasonEnum;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;
use Modules\Maintenance\App\Models\MaintenanceRoute;
use Modules\Maintenance\App\Models\ServiceCenter;
use Modules\Vehicle\App\Models\Vehicle;

class MaintenanceRouteSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Clear existing maintenance routes
        DB::table('maintenance_routes')->delete();

        // Get available drivers, vehicles, service centers, and admins
        $drivers = Driver::pluck('id')->toArray();
        $vehicles = Vehicle::pluck('id')->toArray();
        $serviceCenters = ServiceCenter::pluck('id')->toArray();
        $admins = Admin::pluck('id')->toArray();

        if (empty($drivers)) {
            $this->command->warn('No drivers found. Please seed drivers first.');

            return;
        }

        // Create maintenance routes with different statuses and types
        $totalToCreate = 50;

        for ($i = 0; $i < $totalToCreate; $i++) {
            $driverId = $drivers[array_rand($drivers)];
            $vehicleId = ! empty($vehicles) ? $vehicles[array_rand($vehicles)] : null;

            // Determine status based on index to create variety
            $statusIndex = $i % 6;
            $status = match ($statusIndex) {
                0 => MaintenanceRouteStatusEnum::PENDING,
                1 => MaintenanceRouteStatusEnum::APPROVED,
                2 => MaintenanceRouteStatusEnum::IN_PROGRESS,
                3 => MaintenanceRouteStatusEnum::COMPLETED,
                4 => MaintenanceRouteStatusEnum::REJECTED,
                5 => MaintenanceRouteStatusEnum::CANCELLED,
            };

            // Determine type (PERIODIC or CRITICAL)
            $typeIndex = $i % 2;
            $type = $typeIndex === 0 ? ServiceType::PERIODIC : ServiceType::CRITICAL;

            // For APPROVED, IN_PROGRESS, COMPLETED, REJECTED - need service center
            $serviceCenterId = null;
            if (in_array($status, [
                MaintenanceRouteStatusEnum::APPROVED,
                MaintenanceRouteStatusEnum::IN_PROGRESS,
                MaintenanceRouteStatusEnum::COMPLETED,
                MaintenanceRouteStatusEnum::REJECTED,
            ]) && ! empty($serviceCenters)) {
                $serviceCenterId = $serviceCenters[array_rand($serviceCenters)];
            }

            // Scheduled maintenance time: set only if type is PERIODIC, else null
            $scheduledMaintenanceTime = null;
            if ($serviceCenterId && $i % 2 === 0) {
                $scheduledMaintenanceTime = $createdAt->copy()->addDays(random_int(1, 14))->addHours(random_int(8, 18));
            }

            // Generate dates
            $createdAt = now()->subDays(random_int(0, 90));
            $startedAt = null;
            $endedAt = null;

            // For IN_PROGRESS and COMPLETED - need started_at
            // Started_at should be after created_at (when route was approved)
            if (in_array($status, [
                MaintenanceRouteStatusEnum::IN_PROGRESS,
                MaintenanceRouteStatusEnum::COMPLETED,
            ])) {
                // If route is APPROVED or beyond, it was approved some time after creation
                $approvedAt = $createdAt->copy()->addHours(random_int(1, 24));
                $startedAt = $approvedAt->copy()->addHours(random_int(1, 48));
            }

            // For COMPLETED - need ended_at
            if ($status === MaintenanceRouteStatusEnum::COMPLETED) {
                $endedAt = $startedAt ? $startedAt->copy()->addHours(random_int(2, 8)) : $createdAt->copy()->addDays(random_int(1, 7));
            }

            // For APPROVED, REJECTED, IN_PROGRESS, COMPLETED - need reviewed_by and reviewed_at
            $reviewedBy = null;
            $reviewedAt = null;
            if (in_array($status, [
                MaintenanceRouteStatusEnum::APPROVED,
                MaintenanceRouteStatusEnum::REJECTED,
                MaintenanceRouteStatusEnum::IN_PROGRESS,
                MaintenanceRouteStatusEnum::COMPLETED,
            ]) && ! empty($admins)) {
                $reviewedBy = $admins[array_rand($admins)];
                // Reviewed at should be after creation but before started_at (if exists)
                // For routes that are approved, reviewed_at should be when admin approved/rejected
                if ($startedAt) {
                    // If started_at exists, reviewed_at should be between created_at and started_at
                    $reviewedAt = $createdAt->copy()->addHours(random_int(1, 24));
                    // Ensure reviewed_at is before started_at
                    if ($reviewedAt >= $startedAt) {
                        $reviewedAt = $startedAt->copy()->subHours(random_int(1, 12));
                    }
                } else {
                    // For APPROVED/REJECTED routes that haven't started yet
                    $reviewedAt = $createdAt->copy()->addHours(random_int(1, 48));
                }
            }

            // Generate coordinates (Egypt bounds)
            // For IN_PROGRESS and COMPLETED - need start coordinates
            $startLatitude = null;
            $startLongitude = null;
            $endLatitude = null;
            $endLongitude = null;

            if (in_array($status, [
                MaintenanceRouteStatusEnum::IN_PROGRESS,
                MaintenanceRouteStatusEnum::COMPLETED,
            ])) {
                $startLatitude = $this->randomFloat(24.0, 31.5, 7);
                $startLongitude = $this->randomFloat(29.0, 33.0, 7);
            }

            // For routes with service center, use service center location as end point
            if ($serviceCenterId) {
                $serviceCenter = ServiceCenter::find($serviceCenterId);
                if ($serviceCenter) {
                    $endLatitude = $serviceCenter->latitude;
                    $endLongitude = $serviceCenter->longitude;
                }
            }

            // Generate kilometers
            // For IN_PROGRESS and COMPLETED - need start_kilometers
            $startKilometers = null;
            $endKilometers = null;

            if (in_array($status, [
                MaintenanceRouteStatusEnum::IN_PROGRESS,
                MaintenanceRouteStatusEnum::COMPLETED,
            ])) {
                $startKilometers = random_int(10000, 200000);
            }

            // For COMPLETED routes - end kilometers should be >= start kilometers
            if ($status === MaintenanceRouteStatusEnum::COMPLETED && $startKilometers !== null) {
                $endKilometers = $startKilometers + random_int(10, 500);
            }

            // Reject reason for REJECTED status
            $rejectReason = null;
            if ($status === MaintenanceRouteStatusEnum::REJECTED) {
                $rejectReasons = MaintenanceRejectReasonEnum::cases();
                $rejectReason = $rejectReasons[array_rand($rejectReasons)]->value;
            }

            // Notes (optional, add for some routes)
            $notes = null;
            if ($i % 3 === 0) {
                $notes = match ($status) {
                    MaintenanceRouteStatusEnum::COMPLETED => 'Maintenance completed successfully. All checks passed.',
                    MaintenanceRouteStatusEnum::REJECTED => 'Request rejected due to scheduling conflict.',
                    MaintenanceRouteStatusEnum::IN_PROGRESS => 'Maintenance in progress. Estimated completion in 2 hours.',
                    default => 'Routine maintenance check required.',
                };
            }

            // Set created_by (polymorphic) - routes are created by drivers
            $createdById = $driverId;
            $createdByType = Driver::class;

            // Create maintenance route
            MaintenanceRoute::create([
                'type' => $type->value,
                'status' => $status->value,
                'driver_id' => $driverId,
                'vehicle_id' => $vehicleId,
                'service_center_id' => $serviceCenterId,
                'scheduled_maintenance_time' => $scheduledMaintenanceTime,
                'started_at' => $startedAt,
                'start_latitude' => $startLatitude,
                'start_longitude' => $startLongitude,
                'start_kilometers' => $startKilometers,
                'start_odometer_image' => null, // Can be set if needed
                'ended_at' => $endedAt,
                'end_latitude' => $endLatitude,
                'end_longitude' => $endLongitude,
                'end_kilometers' => $endKilometers,
                'end_odometer_image' => null, // Can be set if needed
                'maintenance_receipt_image' => $status === MaintenanceRouteStatusEnum::COMPLETED ? null : null, // Can be set if needed
                'reject_reason' => $rejectReason,
                'notes' => $notes,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
                'created_by_id' => $createdById,
                'created_by_type' => $createdByType,
                'created_at' => $createdAt,
                'updated_at' => $status === MaintenanceRouteStatusEnum::COMPLETED
                    ? $endedAt
                    : ($startedAt ?? $createdAt),
            ]);
        }

        $this->command->info("Created {$totalToCreate} maintenance routes with various statuses and types.");

        $this->seedStatistics('MaintenanceRouteSeeder', [
            'Rows created this run' => $totalToCreate,
            'Rows in maintenance_routes' => MaintenanceRoute::count(),
        ]);
    }

    /**
     * Generate random float within range
     */
    private function randomFloat(float $min, float $max, int $decimals = 7): float
    {
        $scale = pow(10, $decimals);

        return round($min + mt_rand() / mt_getrandmax() * ($max - $min), $decimals);
    }
}
