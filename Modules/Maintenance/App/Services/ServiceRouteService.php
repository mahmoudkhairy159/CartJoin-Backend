<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Core\App\Services\ResourceScheduleConflictService;
use Modules\Maintenance\App\Contracts\ServiceRouteInterface;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteTypeEnum;
use Modules\Maintenance\App\Exports\ServiceRoutesExport;
use Modules\Maintenance\App\Models\ServiceRoute;
use Modules\Maintenance\App\Repositories\ServiceRouteRepository;

class ServiceRouteService implements ServiceRouteInterface
{
    public function __construct(
        protected ServiceRouteRepository $serviceRouteRepository,
        protected ResourceScheduleConflictService $scheduleConflictService,
    ) {}

    // Admin
    public function list(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    ) {
        $query = $this->serviceRouteRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    public function find(
        int $id,
        array $with = [],
        array $selected = []
    ) {
        return $this->serviceRouteRepository->getOneById($id, $with, $selected);
    }

    // Driver
    public function driverList(
        int $driverId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    ) {
        $filters = array_merge($filters, ['driverId' => $driverId]);

        $query = $this->serviceRouteRepository->getAllForDriver(
            $driverId,
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection
        );

        return $query->paginate($perPage);
    }

    public function driverFind(
        int $driverId,
        int $id,
        array $with = [],
        array $selected = []
    ) {
        $route = $this->serviceRouteRepository->getOneByIdForDriver($id, $driverId, $with, $selected);
        if (! $route || $route->driver_id !== $driverId) {
            throw (new ModelNotFoundException)->setModel(ServiceRoute::class, [$id]);
        }

        return $route;
    }

    public function start(int $driverId, array $data)
    {
        if ($this->scheduleConflictService->driverHasInProgressTrip($driverId)) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.cannot_start_service_route_active_trip'));
        }

        if ($this->scheduleConflictService->driverHasInProgressMaintenanceRoute($driverId)) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.cannot_start_service_route_active_maintenance'));
        }

        if ($this->scheduleConflictService->driverHasInProgressServiceRoute($driverId)) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.driver_has_in_progress_route'));
        }

        $data['driver_id'] = $driverId;
        $data['status'] = ServiceRouteStatusEnum::IN_PROGRESS->value;
        $data['started_at'] = now();

        // Set destination_type based on route type
        if (isset($data['type'])) {
            $typeEnum = ServiceRouteTypeEnum::fromValue((int) $data['type']);
            if ($typeEnum) {
                $data['destination_type'] = $typeEnum->destinationModelClass();

                // Get end_latitude and end_longitude from destination
                if (isset($data['destination_id'])) {
                    $destinationModelClass = $data['destination_type'];
                    if (class_exists($destinationModelClass)) {
                        $destination = $destinationModelClass::find($data['destination_id']);
                        if ($destination) {
                            // Set end_latitude and end_longitude from destination
                            if ($destination->latitude !== null) {
                                $data['end_latitude'] = $destination->latitude;
                            }
                            if ($destination->longitude !== null) {
                                $data['end_longitude'] = $destination->longitude;
                            }
                        }
                    }
                }
            }
        }

        // Note: start_latitude, start_longitude, start_odometer_image come from request (already in $data)

        return $this->serviceRouteRepository->createOne($data);
    }

    public function cancel(int $driverId, int $id)
    {
        $route = $this->driverFind($driverId, $id);
        if ($route->status === ServiceRouteStatusEnum::COMPLETED) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.completed_routes_cannot_be_deleted'));
        }

        return $this->serviceRouteRepository->cancelOne($route->id);
    }

    public function end(int $driverId, int $id, array $data)
    {
        $route = $this->driverFind($driverId, $id);

        // Only allow these fields from request: end_kilometers, end_fuel_level, end_odometer_image, fuel_receipt_image, gas_pump_image, notes
        $allowed = [
            'end_kilometers',
            'end_fuel_level',
            'end_odometer_image',
            'fuel_receipt_image',
            'gas_pump_image',
            'notes',
        ];

        $payload = array_intersect_key($data, array_flip($allowed));

        // Validate end_kilometers >= start_kilometers
        if ($route->start_kilometers !== null && isset($payload['end_kilometers']) && $payload['end_kilometers'] < $route->start_kilometers) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.end_kilometers_less_than_start'));
        }

        // Set status and ended_at automatically
        $payload['status'] = ServiceRouteStatusEnum::COMPLETED->value;
        $payload['ended_at'] = now();

        // Calculate total distance traveled
        $totalDistance = $payload['end_kilometers'] - $route->start_kilometers;
        $vehicle = $route->vehicle;
        if ($vehicle !== null) {
            $vehicle->increment('current_mileage', $totalDistance);
        }

        return $this->serviceRouteRepository->updateOne($payload, $route->id);
    }

    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->serviceRouteRepository->getServiceRoutesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.service_routes.no_service_routes_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new ServiceRoutesExport($filters, $chunkSize);
            $fileName = 'service_routes_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return \Maatwebsite\Excel\Facades\Excel::download(
                $export,
                $fileName,
                \Maatwebsite\Excel\Excel::XLSX,
                [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]
            );
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('maintenance::app.service_routes.failed_to_start_export'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
