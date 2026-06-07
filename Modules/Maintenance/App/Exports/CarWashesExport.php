<?php

namespace Modules\Maintenance\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Maintenance\App\Repositories\CarWashRepository;
use Modules\Maintenance\App\resources\Admin\CarWash\CarWashResource;

class CarWashesExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping
{
    use Exportable, FormatsExportDateTimeTrait;

    protected array $filters;

    protected int $chunkSize;

    protected CarWashRepository $carWashRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->carWashRepository = app(CarWashRepository::class);
    }

    public function query()
    {
        return $this->carWashRepository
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
    public function map($carWash): array
    {
        // Use the resource to derive labels and safe nested access
        $resource = (new CarWashResource($carWash));
        $array = $resource->toArray(request());

        return [
            $array['id'],
            $array['title'],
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

