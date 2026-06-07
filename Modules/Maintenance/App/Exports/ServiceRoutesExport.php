<?php

namespace Modules\Maintenance\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Maintenance\App\Repositories\ServiceRouteRepository;
use Modules\Maintenance\App\resources\Admin\ServiceRoute\ServiceRouteResource;

class ServiceRoutesExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping
{
    use Exportable, FormatsExportDateTimeTrait;

    protected array $filters;

    protected int $chunkSize;

    protected ServiceRouteRepository $serviceRouteRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->serviceRouteRepository = app(ServiceRouteRepository::class);
    }

    public function query()
    {
        return $this->serviceRouteRepository
            ->getAll(
                $this->filters,
                ['driver', 'driver.license', 'vehicle', 'destination'],
                [],
                'created_at',
                'desc'
            );
    }

    public function headings(): array
    {
        return [
            'ID',
            'Type',
            'Status',
            'Driver',
            'Vehicle',
            'Destination',
            'Started At',
            'Ended At',
            'Start Kilometers',
            'End Kilometers',
            'Notes',
        ];
    }

    public function map($route): array
    {
        $resource = (new ServiceRouteResource($route));
        $array = $resource->toArray(request());

        return [
            $array['id'],
            $array['type_label'] ?? null,
            $array['status_label'] ?? null,
            $array['driver']['name'] ?? null,
            $array['vehicle']['plate_number'] ?? null,
            $array['destination']['title'] ?? null,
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
