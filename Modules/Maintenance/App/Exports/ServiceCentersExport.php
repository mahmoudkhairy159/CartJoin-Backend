<?php

namespace Modules\Maintenance\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Maintenance\App\Repositories\ServiceCenterRepository;
use Modules\Maintenance\App\resources\Admin\ServiceCenter\ServiceCenterResource;

class ServiceCentersExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping
{
    use Exportable, FormatsExportDateTimeTrait;

    protected array $filters;

    protected int $chunkSize;

    protected ServiceCenterRepository $serviceCenterRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->serviceCenterRepository = app(ServiceCenterRepository::class);
    }

    public function query()
    {
        return $this->serviceCenterRepository
            ->getAll(
                $this->filters,
                ['state', 'city', 'translations'],
                [],
                'created_at',
                'desc',
                []
            );
    }

    /**
     * Define the export headers.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Title',
            'Service Type',
            'Status',
            'State',
            'City',
            'Address',
            'Latitude',
            'Longitude',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map a row for export.
     */
    public function map($serviceCenter): array
    {
        // Use the resource to derive labels and safe nested access
        $resource = (new ServiceCenterResource($serviceCenter));
        $array = $resource->toArray(request());

        return [
            $array['id'],
            $array['title'],
            $array['service_type']['label'] ?? null,
            $array['status']['label'] ?? null,
            $array['state']['name'] ?? null,
            $array['city']['name'] ?? null,
            $array['address'],
            $array['latitude'],
            $array['longitude'],
            $this->formatDateTime($array['created_at'] ?? null),
            $this->formatDateTime($array['updated_at'] ?? null),
        ];
    }

    /**
     * Return the chunk size for export.
     */
    public function chunkSize(): int
    {
        return $this->chunkSize;
    }
}
