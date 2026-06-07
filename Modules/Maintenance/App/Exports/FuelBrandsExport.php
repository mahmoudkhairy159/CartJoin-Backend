<?php

namespace Modules\Maintenance\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Maintenance\App\Repositories\FuelBrandRepository;
use Modules\Maintenance\App\resources\Admin\FuelBrand\FuelBrandResource;

class FuelBrandsExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping
{
    use Exportable, FormatsExportDateTimeTrait;

    protected array $filters;

    protected int $chunkSize;

    protected FuelBrandRepository $fuelBrandRepository;

    public function __construct(array $filters = [], int $chunkSize = 1000)
    {
        $this->filters = $filters;
        $this->chunkSize = $chunkSize;
        $this->fuelBrandRepository = app(FuelBrandRepository::class);
    }

    public function query()
    {
        return $this->fuelBrandRepository
            ->getAll(
                $this->filters,
                ['translations'],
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
            'Description',
            'Status',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map a row for export.
     */
    public function map($fuelBrand): array
    {
        // Use the resource to derive labels and safe nested access
        $resource = (new FuelBrandResource($fuelBrand));
        $array = $resource->toArray(request());

        return [
            $array['id'],
            $array['title'],
            $array['description'] ?? null,
            $array['status']['label'] ?? null,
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

