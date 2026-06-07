<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Services\ResourceScheduleConflictService;
use Modules\Driver\App\Models\Driver;
use Modules\Maintenance\App\Contracts\MaintenanceRouteInterface;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRejectReasonEnum;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;
use Modules\Maintenance\App\Exports\MaintenanceRoutesExport;
use Modules\Maintenance\App\Models\MaintenanceRoute;
use Modules\Maintenance\App\Models\ServiceCenter;
use Modules\Maintenance\App\Repositories\MaintenanceRouteRepository;

class MaintenanceRouteService implements MaintenanceRouteInterface
{
    public function __construct(
        protected MaintenanceRouteRepository $maintenanceRouteRepository,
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
        $query = $this->maintenanceRouteRepository->getAll(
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
        return $this->maintenanceRouteRepository->getOneById($id, $with, $selected);
    }

    public function store(array $data)
    {
        $typeEnum = ServiceType::fromValue((int) $data['type']);
        if ($typeEnum === null) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.invalid_service_type'));
        }

        $serviceCenter = ServiceCenter::query()->find($data['service_center_id']);
        if (! $serviceCenter) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.service_center_not_found'));
        }

        $supportsType = match ($typeEnum) {
            ServiceType::PERIODIC => (bool) $serviceCenter->is_periodic,
            ServiceType::CRITICAL => (bool) $serviceCenter->is_critical,
            ServiceType::BOTH => (bool) $serviceCenter->is_periodic && (bool) $serviceCenter->is_critical,
        };
        if (! $supportsType) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.service_center_not_support_type'));
        }

        $payload = [
            'type' => $data['type'],
            'driver_id' => $data['driver_id'],
            'vehicle_id' => $data['vehicle_id'],
            'reviewed_by' => $data['reviewed_by'] ?? null,
            'reviewed_at' => $data['reviewed_at'] ?? null,
            'service_center_id' => $data['service_center_id'],
            'status' => $data['status'] ?? MaintenanceRouteStatusEnum::APPROVED->value,
            'scheduled_maintenance_time' => $data['scheduled_maintenance_time'] ?? null,
            'notes' => $data['notes'] ?? null,
            'end_latitude' => $serviceCenter->latitude,
            'end_longitude' => $serviceCenter->longitude,
            'created_by_id' => Auth::guard('admin-api')->id(),
            'created_by_type' => \Modules\Admin\App\Models\Admin::class,
        ];

        return $this->maintenanceRouteRepository->createOne($payload);
    }

    public function update(int $id, array $data)
    {
        $route = $this->maintenanceRouteRepository->getOneById($id);
        if (! $route) {
            throw new ModelNotFoundException;
        }

        if ($route->status === MaintenanceRouteStatusEnum::COMPLETED) {
            throw new \InvalidArgumentException(__('maintenance::app.maintenance_routes.cannot_update_completed'));
        }

        if (isset($data['type'])) {
            $typeEnum = ServiceType::fromValue((int) $data['type']);
            if ($typeEnum === null) {
                throw new \InvalidArgumentException(__('maintenance::app.validation.invalid_service_type'));
            }
        }

        if (isset($data['service_center_id'])) {
            $serviceCenter = ServiceCenter::query()->find($data['service_center_id']);
            if (! $serviceCenter) {
                throw new \InvalidArgumentException(__('maintenance::app.validation.service_center_not_found'));
            }
            $typeEnum = isset($data['type']) ? ServiceType::fromValue((int) $data['type']) : $route->type;
            if ($typeEnum) {
                $supportsType = match ($typeEnum) {
                    ServiceType::PERIODIC => (bool) $serviceCenter->is_periodic,
                    ServiceType::CRITICAL => (bool) $serviceCenter->is_critical,
                    ServiceType::BOTH => (bool) $serviceCenter->is_periodic && (bool) $serviceCenter->is_critical,
                };
                if (! $supportsType) {
                    throw new \InvalidArgumentException(__('maintenance::app.validation.service_center_not_support_type'));
                }
            }
        }

        $allowed = [
            'type', 'driver_id', 'vehicle_id', 'service_center_id', 'status', 'scheduled_maintenance_time', 'notes',
        ];
        $payload = array_intersect_key($data, array_flip($allowed));

        if (isset($payload['service_center_id']) && ! isset($payload['end_latitude'])) {
            $serviceCenter = ServiceCenter::query()->find($payload['service_center_id']);
            if ($serviceCenter) {
                $payload['end_latitude'] = $serviceCenter->latitude;
                $payload['end_longitude'] = $serviceCenter->longitude;
            }
        }

        return $this->maintenanceRouteRepository->updateOne($payload, $id);
    }

    public function destroy(int $id)
    {
        $route = $this->maintenanceRouteRepository->getOneById($id);
        if (! $route) {
            throw new ModelNotFoundException;
        }

        if ($route->status === MaintenanceRouteStatusEnum::COMPLETED) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.completed_routes_cannot_be_deleted'));
        }

        return $this->maintenanceRouteRepository->deleteOne($id);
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

        $query = $this->maintenanceRouteRepository->getAll(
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
        $route = $this->maintenanceRouteRepository->getOneById($id, $with, $selected);
        if (! $route || $route->driver_id !== $driverId) {
            throw (new ModelNotFoundException)->setModel(MaintenanceRoute::class, [$id]);
        }

        return $route;
    }

    public function request(int $driverId, array $data)
    {
        $inProgressRoute = $this->maintenanceRouteRepository->getAll([
            'driverId' => $driverId,
            'status' => [MaintenanceRouteStatusEnum::IN_PROGRESS->value, MaintenanceRouteStatusEnum::PENDING->value, MaintenanceRouteStatusEnum::APPROVED->value],
        ])->exists();

        if ($inProgressRoute) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.driver_has_in_progress_or_pending_route'));
        }

        $typeEnum = ServiceType::fromValue((int) $data['type']);
        if ($typeEnum === null) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.invalid_service_type'));
        }

        $data['driver_id'] = $driverId;
        $data['status'] = MaintenanceRouteStatusEnum::PENDING->value;
        $data['created_by_id'] = $driverId;
        $data['created_by_type'] = Driver::class;

        return $this->maintenanceRouteRepository->createOne($data);
    }

    public function start(int $driverId, int $id, array $data)
    {
        $approvedRoute = $this->maintenanceRouteRepository->getAll([
            'driverId' => $driverId,
            'status' => MaintenanceRouteStatusEnum::APPROVED->value,
        ])->exists();

        if (! $approvedRoute) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.not-approved-or-already-started'));
        }

        if ($this->scheduleConflictService->driverHasInProgressTrip($driverId)) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.cannot_start_maintenance_active_trip'));
        }

        if ($this->scheduleConflictService->driverHasInProgressServiceRoute($driverId)) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.cannot_start_maintenance_active_service_route'));
        }

        if ($this->scheduleConflictService->driverHasInProgressMaintenanceRoute($driverId)) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.driver_has_in_progress_or_pending_route'));
        }

        $data['driver_id'] = $driverId;

        $data['status'] = MaintenanceRouteStatusEnum::IN_PROGRESS->value;
        $data['started_at'] = now();

        return $this->maintenanceRouteRepository->updateOne($data, $id);
    }

    public function cancel(int $driverId, int $id)
    {
        $route = $this->driverFind($driverId, $id);

        if ($route->status === MaintenanceRouteStatusEnum::COMPLETED) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.completed_routes_cannot_be_deleted'));
        }

        return $this->maintenanceRouteRepository->updateOne([
            'status' => MaintenanceRouteStatusEnum::CANCELLED->value,
        ], $route->id);
    }

    public function end(int $driverId, int $id, array $data)
    {
        $route = $this->driverFind($driverId, $id);
        if ($route->status !== MaintenanceRouteStatusEnum::IN_PROGRESS) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.not-in-progress-route'));
        }
        $allowed = [
            'end_kilometers',
            'end_latitude',
            'end_longitude',
            'end_odometer_image',
            'maintenance_receipt_image',
            'notes',
        ];

        $payload = array_intersect_key($data, array_flip($allowed));

        if ($route->start_kilometers !== null && isset($payload['end_kilometers']) && $payload['end_kilometers'] < $route->start_kilometers) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.end_kilometers_less_than_start'));
        }

        $payload['status'] = MaintenanceRouteStatusEnum::COMPLETED->value;
        $payload['ended_at'] = now();

        // Calculate total distance traveled
        $totalDistance = $payload['end_kilometers'] - $route->start_kilometers;

        // Update the vehicle's current mileage and last maintenance date
        $vehicle = $route->vehicle;
        if ($vehicle !== null) {
            $vehicle->update([
                'current_mileage' => $vehicle->current_mileage + $totalDistance,
                'last_maintenance_date' => now(),
            ]);
        }

        return $this->maintenanceRouteRepository->updateOne($payload, $route->id);
    }

    public function accept(int $id, array $data = [])
    {
        $admin = Auth::guard('admin-api')->user();
        $route = $this->maintenanceRouteRepository->getOneById($id);

        if (! $route) {
            throw new ModelNotFoundException;
        }

        if ($route->status !== MaintenanceRouteStatusEnum::PENDING) {
            throw new \InvalidArgumentException(__('maintenance::app.maintenance_routes.cannot_accept_non_pending'));
        }

        $serviceCenter = ServiceCenter::query()->find($data['service_center_id']);
        if (! $serviceCenter) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.service_center_not_found'));
        }

        $typeEnum = $route->type;
        if ($typeEnum === null) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.invalid_service_type'));
        }

        // Check if the service center supports the route type requested
        $supportsType = match ($typeEnum) {
            ServiceType::PERIODIC => (bool) $serviceCenter->is_periodic,
            ServiceType::CRITICAL => (bool) $serviceCenter->is_critical,
            ServiceType::BOTH => (bool) $serviceCenter->is_periodic && (bool) $serviceCenter->is_critical,
        };
        if (! $supportsType) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.service_center_not_support_type'));
        }
        $payload = [
            'service_center_id' => $data['service_center_id'],
            'end_latitude' => $serviceCenter->latitude,
            'end_longitude' => $serviceCenter->longitude,
            'status' => MaintenanceRouteStatusEnum::APPROVED->value,
            'reject_reason' => null,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ];

        if (isset($data['vehicle_id'])) {
            $payload['vehicle_id'] = $data['vehicle_id'];
        }

        if (isset($data['notes'])) {
            $payload['notes'] = $data['notes'];
        }

        return $this->maintenanceRouteRepository->updateOne($payload, $route->id);
    }

    public function reject(int $id, array $data)
    {
        $admin = Auth::guard('admin-api')->user();
        $route = $this->maintenanceRouteRepository->getOneById($id);
        if (! $route) {
            throw new ModelNotFoundException;
        }

        if (! isset($data['reject_reason'])) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.validation_error'));
        }

        if ($route->status === MaintenanceRouteStatusEnum::COMPLETED || $route->status === MaintenanceRouteStatusEnum::CANCELLED) {
            throw new \InvalidArgumentException(__('maintenance::app.maintenance_routes.cannot_reject_after_completion'));
        }

        $rejectEnum = MaintenanceRejectReasonEnum::fromValue((int) $data['reject_reason']);
        if (! $rejectEnum) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.validation_error'));
        }

        $payload = [
            'status' => MaintenanceRouteStatusEnum::REJECTED->value,
            'reject_reason' => $rejectEnum->value,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ];

        if (isset($data['notes'])) {
            $payload['notes'] = $data['notes'];
        }

        return $this->maintenanceRouteRepository->updateOne($payload, $route->id);
    }

    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->maintenanceRouteRepository->getMaintenanceRoutesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.maintenance_routes.no_maintenance_routes_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new MaintenanceRoutesExport($filters, $chunkSize);
            $fileName = 'maintenance_routes_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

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
                'message' => __('maintenance::app.maintenance_routes.failed_to_start_export'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
