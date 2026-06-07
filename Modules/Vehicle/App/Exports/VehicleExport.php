<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Modules\Vehicle\App\Enums\FuelTypeEnum;
use Modules\Vehicle\App\Repositories\VehicleRepository;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class VehicleExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
{
    use Exportable, FormatsExportDateTimeTrait;

    public function __construct(
        protected array $filters = [],
        protected int $chunkSize = 1000
    ) {}

    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $vehicleRepository = app(VehicleRepository::class);

        return $vehicleRepository->filter($this->filters)
            ->with([
                'vehicleBrand',
                'vehicleModel',
                'vehicleModelType',
                'country',
                'driver',
                'createdBy',
                'updatedBy',
            ])
            ->orderBy('id', 'desc');
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Plate Number',
            'Brand',
            'Model',
            'Model Type',
            'Body Type',
            'Gearbox',
            'Fuel Type',
            'Year',
            'Capacity',
            'Country',
            'Driver',
            'Insurance Expiry',
            'Registration Expiry',
            'Last Maintenance Date',
            'Current Mileage',
            'Is Owned',
            'Status',
            'Created By',
            'Updated By',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($vehicle): array
    {
        return [
            $vehicle->id,
            $vehicle->plate_number ?? 'N/A',
            $vehicle->vehicleBrand->title ?? 'N/A',
            $vehicle->vehicleModel->title ?? 'N/A',
            $vehicle->vehicleModelType->title ?? 'N/A',
            ($vehicle->body_type?->label() ?? 'N/A'),
            ($vehicle->gearbox ? ($vehicle->gearbox?->label() ?? $vehicle->gearbox) : 'N/A'),
            ($vehicle->fuel_type ? (FuelTypeEnum::tryFrom($vehicle->fuel_type)?->label() ?? $vehicle->fuel_type) : 'N/A'),
            $vehicle->year ?? 'N/A',
            $vehicle->capacity ?? 'N/A',
            $vehicle->country?->name ?? 'N/A',
            $vehicle->driver?->name ?? 'N/A',
            $this->formatDate($vehicle->insurance_expiry),
            $this->formatDate($vehicle->registration_expiry),
            ($vehicle->lastMaintenanceRoute && $vehicle->lastMaintenanceRoute->first()?->ended_at) ? $this->formatDateTime($vehicle->lastMaintenanceRoute->first()->ended_at) : 'N/A',
            $vehicle->current_mileage ?? 'N/A',
            $vehicle->is_owned ?? 1,
            $vehicle->status?->label() ?? 'N/A',
            $vehicle->createdBy?->name ?? 'N/A',
            $vehicle->updatedBy?->name ?? 'N/A',
            $this->formatDateTime($vehicle->created_at),
            $this->formatDateTime($vehicle->updated_at),
        ];
    }

    /**
     * Chunk size for reading data.
     */
    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    /**
     * Apply styles to the worksheet.
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
            'A1:AE1' => [
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }
}
