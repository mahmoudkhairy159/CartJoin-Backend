<?php

namespace Modules\Maintenance\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Maintenance\App\Repositories\EmergencyRepository;
use Modules\Maintenance\App\resources\Admin\Emergency\EmergencyResource;

class EmergenciesExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping
{
    use Exportable, FormatsExportDateTimeTrait;

    protected array $filters;

    protected int $chunkSize;

    protected EmergencyRepository $emergencyRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->emergencyRepository = app(EmergencyRepository::class);
    }

    public function query()
    {
        return $this->emergencyRepository
            ->getAll(
                $this->filters,
                ['driver', 'driver.license', 'vehicle', 'trip', 'serviceCenter', 'replacementDriver', 'replacementVehicle', 'reviewedBy'],
                [],
                'created_at',
                'desc'
            );
    }

    public function headings(): array
    {
        return [
            'ID',
            'Emergency Code',
            'Type',
            'Status',
            'Priority',
            'Driver',
            'Vehicle',
            'Trip Code',
            'Service Center',
            'Replacement Driver',
            'Replacement Vehicle',
            'Support Name',
            'Support Phone',
            'Description',
            'Address',
            'Reported At',
            'Acknowledged At',
            'Resolved At',
        ];
    }

    public function map($emergency): array
    {
        $resource = (new EmergencyResource($emergency));
        $array = $resource->toArray(request());

        return [
            $array['id'],
            $array['emergency_code'],
            $array['type_label'] ?? null,
            $array['status_label'] ?? null,
            $array['priority_label'] ?? null,
            $array['driver']['name'] ?? null,
            $array['vehicle']['plate_number'] ?? null,
            $array['trip']['code'] ?? null,
            $array['service_center']['title'] ?? null,
            $array['replacement_driver']['name'] ?? null,
            $array['replacement_vehicle']['plate_number'] ?? null,
            $array['support']['name'] ?? null,
            $array['support']['phone'] ?? null,
            $array['description'] ?? null,
            $array['location']['address'] ?? null,
            $this->formatDateTime($array['reported_at'] ?? null),
            $this->formatDateTime($array['acknowledged_at'] ?? null),
            $this->formatDateTime($array['resolved_at'] ?? null),
        ];
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }
}
