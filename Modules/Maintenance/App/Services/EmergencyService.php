<?php

namespace Modules\Maintenance\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Maintenance\App\Contracts\EmergencyInterface;
use Modules\Maintenance\App\Enums\Emergency\EmergencyStatus;
use Modules\Maintenance\App\Enums\Emergency\EmergencyType;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;
use Modules\Maintenance\App\Exports\EmergenciesExport;
use Modules\Maintenance\App\Models\Emergency;
use Modules\Maintenance\App\Models\ServiceCenter;
use Modules\Maintenance\App\Repositories\EmergencyRepository;
use Modules\Maintenance\App\Repositories\MaintenanceRouteRepository;
use Modules\Trip\App\Enums\TripStatusEnum;
use Modules\Trip\App\Models\Trip;

class EmergencyService implements EmergencyInterface
{
    use UploadFileTrait;

    protected EmergencyRepository $emergencyRepository;

    protected MaintenanceRouteRepository $maintenanceRouteRepository;

    public function __construct(
        EmergencyRepository $emergencyRepository,
        MaintenanceRouteRepository $maintenanceRouteRepository
    ) {
        $this->emergencyRepository = $emergencyRepository;
        $this->maintenanceRouteRepository = $maintenanceRouteRepository;
    }

    // Admin
    public function list(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    ) {
        $query = $this->emergencyRepository->getAll(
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
        return $this->emergencyRepository->getOneById($id, $with, $selected);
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

        $query = $this->emergencyRepository->getAll(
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
        $emergency = $this->emergencyRepository->getOneById($id, $with, $selected);
        if (! $emergency || $emergency->driver_id !== $driverId) {
            throw (new ModelNotFoundException)->setModel(Emergency::class, [$id]);
        }

        return $emergency;
    }

    public function driverFindByTripId(
        int $driverId,
        int $tripId,
        array $with = [],
        array $selected = []
    ) {
        // Verify driver is assigned to this trip
        $trip = Trip::find($tripId);
        if (! $trip) {
            throw (new ModelNotFoundException)->setModel(Trip::class, [$tripId]);
        }

        if ($trip->driver_id !== $driverId) {
            throw new \InvalidArgumentException(__('maintenance::app.emergency.driver_not_assigned_to_trip'));
        }

        // Find emergency by trip_id (a trip should have only one emergency)
        $emergency = $this->emergencyRepository->getAll(
            ['trip_id' => $tripId],
            $with,
            $selected
        )->first();

        if (! $emergency) {
            throw (new ModelNotFoundException)->setModel(Emergency::class);
        }

        // Double check the emergency belongs to this driver
        if ($emergency->driver_id !== $driverId) {
            throw (new ModelNotFoundException)->setModel(Emergency::class);
        }

        return $emergency;
    }

    public function submit(int $driverId, array $data)
    {
        // Validate emergency type
        $typeEnum = EmergencyType::fromValue((int) $data['type']);
        if ($typeEnum === null) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.invalid_service_type'));
        }

        // Validate trip_id is provided (required by validation, but double-check here)
        $tripId = $data['trip_id'] ?? null;
        if (! $tripId) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.trip_id_required'));
        }

        // Verify trip exists and is assigned to this driver
        $trip = Trip::find($tripId);
        if (! $trip) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.trip_not_found'));
        }

        if ($trip->driver_id !== $driverId) {
            throw new \InvalidArgumentException(__('maintenance::app.emergency.driver_not_assigned_to_trip'));
        }

        // Verify trip status is SCHEDULED or IN_PROGRESS
        $allowedStatuses = [
            TripStatusEnum::SCHEDULED->value,
            TripStatusEnum::IN_PROGRESS->value,
        ];

        if (! in_array($trip->status->value, $allowedStatuses, true)) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.trip_must_be_scheduled_or_in_progress'));
        }

        $attachment = $data['attachment'] ?? null;
        unset($data['attachment']);

        // Check if the driver already has a non-resolved emergency for this trip
        // A trip should have only one emergency, and it should be resolved before creating a new one
        $nonResolvedStatuses = [
            EmergencyStatus::OPEN->value,
            EmergencyStatus::ACKNOWLEDGED->value,
            EmergencyStatus::IN_PROGRESS->value,
        ];

        $existingEmergency = $this->emergencyRepository->getAll([
            'driverId' => $driverId,
            'tripId' => $tripId,
            'status' => $nonResolvedStatuses,
        ])->first();

        if ($existingEmergency) {
            throw new \InvalidArgumentException(__('maintenance::app.emergency.driver_has_open_emergency_on_trip'));
        }

        // Generate unique emergency code
        $data['emergency_code'] = $this->emergencyRepository->generateEmergencyCode();
        $data['driver_id'] = $driverId;
        $data['status'] = EmergencyStatus::OPEN->value;
        $data['reported_at'] = now();

        // Update trip has_emergency_request to 1
        $trip->update(['has_emergency_request' => 1]);

        $emergency = $this->emergencyRepository->createOne($data);

        if ($attachment !== null && $attachment !== '') {
            $emergency->attachment = $this->resolveUploadedOrPresignedFile(
                $attachment,
                Emergency::FILES_DIRECTORY,
                $emergency
            );
            $emergency->save();
        }

        return $emergency->fresh();
    }

    public function acknowledge(int $id, int $adminId)
    {
        $emergency = $this->emergencyRepository->getOneById($id);
        if (! $emergency) {
            throw new ModelNotFoundException;
        }

        if ($emergency->status !== EmergencyStatus::OPEN) {
            throw new \InvalidArgumentException(__('maintenance::app.emergency.cannot_acknowledge_non_open'));
        }

        $data = [
            'status' => EmergencyStatus::ACKNOWLEDGED->value,
            'acknowledged_at' => now(),
            'reviewed_by' => $adminId,
        ];

        return $this->emergencyRepository->updateOne($data, $id);
    }

    public function assignServiceCenter(int $id, array $data)
    {
        $emergency = $this->emergencyRepository->getOneById($id);
        if (! $emergency) {
            throw new ModelNotFoundException;
        }

        if (! isset($data['service_center_id'])) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.service_center_not_found'));
        }

        // Verify service center exists
        $serviceCenter = ServiceCenter::find($data['service_center_id']);
        if (! $serviceCenter) {
            throw new \InvalidArgumentException(__('maintenance::app.validation.service_center_not_found'));
        }

        $updateData = [
            'service_center_id' => $data['service_center_id'],
        ];

        // Update status to IN_PROGRESS if not already
        if ($emergency->status === EmergencyStatus::OPEN || $emergency->status === EmergencyStatus::ACKNOWLEDGED) {
            $updateData['status'] = EmergencyStatus::IN_PROGRESS->value;
        }

        if (isset($data['reviewed_by'])) {
            $updateData['reviewed_by'] = $data['reviewed_by'];
        }

        // Create maintenance route from emergency location to service center
        // Use CRITICAL type since it's an emergency
        $maintenanceRouteData = [
            'type' => ServiceType::CRITICAL->value,
            'status' => MaintenanceRouteStatusEnum::APPROVED->value,
            'driver_id' => $emergency->driver_id,
            'vehicle_id' => $emergency->vehicle_id,
            'service_center_id' => $serviceCenter->id,
            'start_latitude' => $emergency->latitude,
            'start_longitude' => $emergency->longitude,
            'end_latitude' => $serviceCenter->latitude,
            'end_longitude' => $serviceCenter->longitude,
            // started_at will be set when driver starts the route
        ];

        // Create the maintenance route
        $maintenanceRoute = $this->maintenanceRouteRepository->createOne($maintenanceRouteData);

        // Save the maintenance route ID to the emergency
        $updateData['maintenance_route_id'] = $maintenanceRoute->id;

        // Auto-resolve after service center assignment
        $updateData['status'] = EmergencyStatus::RESOLVED->value;
        $updateData['resolved_at'] = now();

        return $this->emergencyRepository->updateOne($updateData, $id);
    }

    public function assignSupporter(int $id, array $data)
    {
        $emergency = $this->emergencyRepository->getOneById($id);
        if (! $emergency) {
            throw new ModelNotFoundException;
        }

        $updateData = [];

        // Assign replacement driver if provided
        if (isset($data['replacement_driver_id'])) {
            $updateData['replacement_driver_id'] = $data['replacement_driver_id'];
        }

        // Assign replacement vehicle if provided
        if (isset($data['replacement_vehicle_id'])) {
            $updateData['replacement_vehicle_id'] = $data['replacement_vehicle_id'];
        }

        // Assign support type and details
        if (isset($data['support_type'])) {
            $updateData['support_type'] = $data['support_type'];
        }

        if (isset($data['support_name'])) {
            $updateData['support_name'] = $data['support_name'];
        }

        if (isset($data['support_phone'])) {
            $updateData['support_phone'] = $data['support_phone'];
        }

        // Auto-resolve after supporter assignment
        $updateData['status'] = EmergencyStatus::IN_PROGRESS->value;

        if (isset($data['reviewed_by'])) {
            $updateData['reviewed_by'] = $data['reviewed_by'];
        }

        return $this->emergencyRepository->updateOne($updateData, $id);
    }

    public function resolve(int $id, int $adminId)
    {
        $emergency = $this->emergencyRepository->getOneById($id);
        if (! $emergency) {
            throw new ModelNotFoundException;
        }

        if ($emergency->status === EmergencyStatus::RESOLVED) {
            throw new \InvalidArgumentException(__('maintenance::app.emergency.already_resolved'));
        }

        if (empty($emergency->support_name) || empty($emergency->support_phone)) {
            throw new \InvalidArgumentException(__('maintenance::app.emergency.supporter_not_assigned'));
        }

        $data = [
            'status' => EmergencyStatus::RESOLVED->value,
            'resolved_at' => now(),
            'reviewed_by' => $adminId,
        ];

        return $this->emergencyRepository->updateOne($data, $id);
    }

    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->emergencyRepository->getEmergenciesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.emergency.no_emergencies_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new EmergenciesExport($filters, $chunkSize);
            $fileName = 'emergencies_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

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
                'message' => __('maintenance::app.emergency.failed_to_start_export'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
