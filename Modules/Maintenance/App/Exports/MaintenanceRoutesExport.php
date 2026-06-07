<?php

namespace Modules\Maintenance\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Maintenance\App\Repositories\MaintenanceRouteRepository;
use Modules\Maintenance\App\resources\Admin\MaintenanceRoute\MaintenanceRouteResource;

class MaintenanceRoutesExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping
{
    use Exportable, FormatsExportDateTimeTrait;

    protected array $filters;

    protected int $chunkSize;

    protected MaintenanceRouteRepository $maintenanceRouteRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->maintenanceRouteRepository = app(MaintenanceRouteRepository::class);
    }

    public function query()
    {
        return $this->maintenanceRouteRepository
            ->getAll(
                $this->filters,
                ['driver', 'vehicle', 'serviceCenter', 'driver.license', 'vehicle.vehicleBrand', 'vehicle.vehicleModel', 'vehicle.vehicleModelType'],
                [],
                'created_at',
                'desc'
            );
    }

    public function headings(): array
    {
        return [
            'ID',
            'Driver',
            'Vehicle',
            'Type',
            'Status',
            'Service Center',
            'Scheduled Maintenance Time',
            'Started At',
            'Ended At',
            'Start Kilometers',
            'End Kilometers',
            'Notes',
        ];
    }

    public function map($route): array
    {
        $resource = (new MaintenanceRouteResource($route));
        $array = $resource->toArray(request());

        return [
            $array['id'],
            $array['driver']['name'] ?? null,
            $array['vehicle']['plate_number'] ?? null,
            $array['type_label'] ?? null,
            $array['status_label'] ?? null,
            $array['service_center']['title'] ?? null,
            $this->formatDateTime($array['scheduled_maintenance_time'] ?? null),
            $this->formatDateTime($array['start_point']['started_at'] ?? null),
            $this->formatDateTime($array['end_point']['ended_at'] ?? null),
            $array['start_point']['kilometers'] ?? null,
            $array['end_point']['kilometers'] ?? null,
            $array['notes'] ?? null,
        ];
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }
}

