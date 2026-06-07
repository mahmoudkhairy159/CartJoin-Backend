<?php

namespace Modules\Maintenance\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Driver\App\Models\Driver;
use Modules\Maintenance\App\Enums\Emergency\EmergencyPriority;
use Modules\Maintenance\App\Enums\Emergency\EmergencyStatus;
use Modules\Maintenance\App\Enums\Emergency\EmergencyType;
use Modules\Maintenance\App\Enums\Emergency\SupportType;
use Modules\Maintenance\App\Models\Emergency;
use Modules\Maintenance\App\Models\MaintenanceRoute;
use Modules\Maintenance\App\Models\ServiceCenter;
use Modules\Maintenance\App\Repositories\EmergencyRepository;
use Modules\Trip\App\Models\Trip;
use Modules\Vehicle\App\Models\Vehicle;

class EmergencySeeder extends Seeder
{
    use ReportsSeederStatistics;

    protected EmergencyRepository $emergencyRepository;

    public function __construct()
    {
        $this->emergencyRepository = app(EmergencyRepository::class);
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Clear existing emergencies
        DB::table('emergencies')->delete();

        // Get available drivers, vehicles, trips, service centers, maintenance routes, and admins
        $drivers = Driver::pluck('id')->toArray();
        $vehicles = Vehicle::pluck('id')->toArray();
        $trips = Trip::pluck('id')->toArray();
        $serviceCenters = ServiceCenter::pluck('id')->toArray();
        $maintenanceRoutes = MaintenanceRoute::pluck('id')->toArray();
        $admins = Admin::pluck('id')->toArray();

        if (empty($drivers)) {
            $this->command->warn('No drivers found. Please seed drivers first.');
            $this->seedStatistics('EmergencySeeder', [
                'Status' => 'skipped — no drivers',
            ]);

            return;
        }

        // Create emergencies with different statuses, types, priorities, and support types
        $totalToCreate = 50;

        for ($i = 0; $i < $totalToCreate; $i++) {
            $driverId = $drivers[array_rand($drivers)];
            $vehicleId = ! empty($vehicles) && random_int(0, 1) ? $vehicles[array_rand($vehicles)] : null;
            $tripId = ! empty($trips) && random_int(0, 1) ? $trips[array_rand($trips)] : null;

            // Determine status based on index to create variety
            $statusIndex = $i % 4;
            $status = match ($statusIndex) {
                0 => EmergencyStatus::OPEN,
                1 => EmergencyStatus::ACKNOWLEDGED,
                2 => EmergencyStatus::IN_PROGRESS,
                3 => EmergencyStatus::RESOLVED,
            };

            // Determine type (MEDICAL, VEHICLE, OTHER)
            $typeIndex = $i % 2;
            $type = match ($typeIndex) {
                0 => EmergencyType::MEDICAL,
                1 => EmergencyType::VEHICLE,
            };

            // Determine priority (LOW, MEDIUM, HIGH, CRITICAL)
            $priorityIndex = $i % 4;
            $priority = match ($priorityIndex) {
                0 => EmergencyPriority::LOW,
                1 => EmergencyPriority::MEDIUM,
                2 => EmergencyPriority::HIGH,
                3 => EmergencyPriority::CRITICAL,
            };

            // Determine support type (MECHANIC, MEDICAL, DRIVER, OTHER)
            $supportTypeIndex = $i % 2;
            $supportType = match ($supportTypeIndex) {
                0 => SupportType::MECHANIC,
                1 => SupportType::MEDICAL,
            };

            // Generate emergency code
            $emergencyCode = $this->generateEmergencyCode($i);

            // Generate dates
            $reportedAt = now()->subDays(random_int(0, 30))->subHours(random_int(0, 23));
            $acknowledgedAt = null;
            $resolvedAt = null;

            // For ACKNOWLEDGED, IN_PROGRESS, RESOLVED - need acknowledged_at
            if (in_array($status, [
                EmergencyStatus::ACKNOWLEDGED,
                EmergencyStatus::IN_PROGRESS,
                EmergencyStatus::RESOLVED,
            ])) {
                $acknowledgedAt = $reportedAt->copy()->addMinutes(random_int(5, 60));
            }

            // For IN_PROGRESS and RESOLVED - can have service center and maintenance route
            $serviceCenterId = null;
            $maintenanceRouteId = null;
            if (in_array($status, [
                EmergencyStatus::IN_PROGRESS,
                EmergencyStatus::RESOLVED,
            ])) {
                if (! empty($serviceCenters) && random_int(0, 1)) {
                    $serviceCenterId = $serviceCenters[array_rand($serviceCenters)];
                }
                if (! empty($maintenanceRoutes) && random_int(0, 1)) {
                    $maintenanceRouteId = $maintenanceRoutes[array_rand($maintenanceRoutes)];
                }
            }

            // For RESOLVED - need resolved_at
            if ($status === EmergencyStatus::RESOLVED) {
                $resolvedAt = $acknowledgedAt
                    ? $acknowledgedAt->copy()->addHours(random_int(1, 48))
                    : $reportedAt->copy()->addHours(random_int(2, 72));
            }

            // Replacement driver/vehicle (for some emergencies)
            $replacementDriverId = null;
            $replacementVehicleId = null;
            if (in_array($status, [
                EmergencyStatus::IN_PROGRESS,
                EmergencyStatus::RESOLVED,
            ]) && random_int(0, 1)) {
                if (! empty($drivers)) {
                    $replacementDriverId = $drivers[array_rand($drivers)];
                    // Ensure replacement driver is different from original
                    while ($replacementDriverId === $driverId && count($drivers) > 1) {
                        $replacementDriverId = $drivers[array_rand($drivers)];
                    }
                }
                if (! empty($vehicles)) {
                    $replacementVehicleId = $vehicles[array_rand($vehicles)];
                    // Ensure replacement vehicle is different from original
                    while ($replacementVehicleId === $vehicleId && count($vehicles) > 1) {
                        $replacementVehicleId = $vehicles[array_rand($vehicles)];
                    }
                }
            }

            // Reviewed by admin (for ACKNOWLEDGED, IN_PROGRESS, RESOLVED)
            $reviewedBy = null;
            if (in_array($status, [
                EmergencyStatus::ACKNOWLEDGED,
                EmergencyStatus::IN_PROGRESS,
                EmergencyStatus::RESOLVED,
            ]) && ! empty($admins)) {
                $reviewedBy = $admins[array_rand($admins)];
            }

            // Generate coordinates (Egypt bounds)
            $latitude = $this->randomFloat(24.0, 31.5, 8);
            $longitude = $this->randomFloat(29.0, 33.0, 8);

            // Generate address
            $address = $this->generateAddress();

            // Generate description based on type
            $description = $this->generateDescription($type, $priority);

            // Support name and phone (for some emergencies)
            $supportName = null;
            $supportPhone = null;
            if (in_array($status, [
                EmergencyStatus::IN_PROGRESS,
                EmergencyStatus::RESOLVED,
            ]) && random_int(0, 1)) {
                $supportName = $this->generateSupportName($supportType);
                $supportPhone = $this->generatePhoneNumber();
            }

            // Create emergency
            Emergency::create([
                'trip_id' => $tripId,
                'driver_id' => $driverId,
                'vehicle_id' => $vehicleId,
                'emergency_code' => $emergencyCode,
                'type' => $type->value,
                'description' => $description,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'address' => $address,
                'status' => $status->value,
                'priority' => $priority->value,
                'replacement_driver_id' => $replacementDriverId,
                'replacement_vehicle_id' => $replacementVehicleId,
                'service_center_id' => $serviceCenterId,
                'maintenance_route_id' => $maintenanceRouteId,
                'support_type' => $supportType->value,
                'support_name' => $supportName,
                'support_phone' => $supportPhone,
                'reported_at' => $reportedAt,
                'acknowledged_at' => $acknowledgedAt,
                'resolved_at' => $resolvedAt,
                'reviewed_by' => $reviewedBy,
                'created_at' => $reportedAt,
                'updated_at' => $resolvedAt ?? $acknowledgedAt ?? $reportedAt,
            ]);
        }

        $this->command->info("Created {$totalToCreate} emergencies with various statuses, types, priorities, and support types.");

        $this->seedStatistics('EmergencySeeder', [
            'Rows created this run' => $totalToCreate,
            'Rows in emergencies' => Emergency::count(),
        ]);
    }

    /**
     * Generate unique emergency code
     */
    private function generateEmergencyCode(int $index): string
    {
        $prefix = 'EMG';
        $timestamp = now()->subDays(random_int(0, 30))->format('YmdHis');
        $random = strtoupper(substr(md5(uniqid((string) $index, true)), 0, 6));

        return $prefix.'-'.$timestamp.'-'.$random;
    }

    /**
     * Generate random float within range
     */
    private function randomFloat(float $min, float $max, int $decimals = 8): float
    {
        $scale = pow(10, $decimals);

        return round($min + mt_rand() / mt_getrandmax() * ($max - $min), $decimals);
    }

    /**
     * Generate address
     */
    private function generateAddress(): string
    {
        $streets = ['Main Street', 'Cairo Road', 'Nile Avenue', 'Pyramid Boulevard', 'Desert Highway'];
        $cities = ['Cairo', 'Alexandria', 'Giza', 'Luxor', 'Aswan'];

        $street = $streets[array_rand($streets)];
        $city = $cities[array_rand($cities)];
        $number = random_int(1, 500);

        return "{$number} {$street}, {$city}, Egypt";
    }

    /**
     * Generate description based on type and priority
     */
    private function generateDescription(EmergencyType $type, EmergencyPriority $priority): string
    {
        $descriptions = match ($type) {
            EmergencyType::MEDICAL => [
                'Driver experiencing chest pain and difficulty breathing. Immediate medical attention required.',
                'Passenger has fainted and needs urgent medical assistance.',
                'Driver feeling unwell and unable to continue driving safely.',
                'Medical emergency: severe allergic reaction observed.',
            ],
            EmergencyType::VEHICLE => [
                'Vehicle engine failure on highway. Vehicle is not operational.',
                'Flat tire detected. Unable to continue journey safely.',
                'Brake system malfunction. Vehicle requires immediate service.',
                'Vehicle breakdown: transmission issue preventing movement.',
            ],
            EmergencyType::OTHER => [
                'Road accident occurred. Multiple vehicles involved.',
                'Weather conditions making it unsafe to continue.',
                'Security concern: suspicious activity in the area.',
                'Unexpected road closure blocking the route.',
            ],
        };

        $baseDescription = $descriptions[array_rand($descriptions)];
        $priorityNote = match ($priority) {
            EmergencyPriority::CRITICAL => ' CRITICAL PRIORITY - Immediate response required!',
            EmergencyPriority::HIGH => ' HIGH PRIORITY - Urgent attention needed.',
            EmergencyPriority::MEDIUM => ' Medium priority - Response needed soon.',
            EmergencyPriority::LOW => ' Low priority - Standard response acceptable.',
        };

        return $baseDescription.$priorityNote;
    }

    /**
     * Generate support name based on support type
     */
    private function generateSupportName(SupportType $supportType): string
    {
        return match ($supportType) {
            SupportType::MECHANIC => 'Ahmed Mechanical Services',
            SupportType::MEDICAL => 'Dr. Mohamed Emergency Medical',
            SupportType::DRIVER => 'Backup Driver Service',
            SupportType::OTHER => 'Emergency Support Team',
        };
    }

    /**
     * Generate phone number
     */
    private function generatePhoneNumber(): string
    {
        return '+20'.random_int(1000000000, 1999999999);
    }
}
