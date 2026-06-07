<?php

namespace Modules\Maintenance\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Maintenance\App\Repositories\GasStationRepository;
use Modules\Maintenance\App\resources\Admin\GasStation\GasStationResource;

class GasStationsExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping
{
    use Exportable, FormatsExportDateTimeTrait;

    protected array $filters;

    protected int $chunkSize;

    protected GasStationRepository $gasStationRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->gasStationRepository = app(GasStationRepository::class);
    }

    public function query()
    {
        return $this->gasStationRepository
            ->getAll(
                $this->filters,
                ['state', 'city', 'fuelBrand', 'translations'],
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
            'Fuel Type',
            'Fuel Brand',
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
    public function map($gasStation): array
    {
        // Use the resource to derive labels and safe nested access
        $resource = (new GasStationResource($gasStation));
        $array = $resource->toArray(request());

        return [
            $array['id'],
            $array['title'],
            $array['fuel_type']['label'] ?? null,
            $array['fuel_brand']['title'] ?? null,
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
