<?php

declare(strict_types=1);

namespace Modules\Driver\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Modules\Driver\App\Enums\DriverLicenseClass;
use Modules\Driver\App\Enums\DriverLicensePlateType;
use Modules\Driver\App\Repositories\DriverRepository;
use Modules\Driver\App\Support\FormatsDriverLicenseFields;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DriversExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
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
        $repository = app(DriverRepository::class);

        return $repository->filter($this->filters)
            ->with([
                'profile',
                'license',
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
            'Name',
            'Email',
            'Phone',
            'Status',
            'Blocked',
            'Preferable Language',
            'Date of Birth',
            'Emergency Contact',
            'Alternate Number',
            'Home Area',
            'Address',
            'Address LAT',
            'Address LONG',
            'Parking Address',
            'Parking Address LAT',
            'Parking Address LONG',
            'Nationality',
            'National ID',
            'License Number',
            'License Issue Date',
            'License Expiry Date',
            'Allowed Vehicles',
            'License Class',
            'License Issuing Authority',
            'License Is Valid',
            'Last Login',
            'Phone Verified',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($driver): array
    {
        return [
            $driver->id,
            $driver->name,
            $driver->email,
            $driver->phone,
            $driver->status ? 'Active' : 'Inactive',
            $driver->blocked ? 'Yes' : 'No',
            $driver->profile->preferred_locale ?? 'N/A',
            $driver->profile->date_of_birth ?? 'N/A',
            $driver->profile->emergency_contact ?? 'N/A',
            $driver->profile->alternate_number ?? 'N/A',
            $driver->profile->home_area ? $driver->profile->homeArea->name : 'N/A',
            $driver->profile->address ?? 'N/A',
            $driver->profile->address_latitude ?? 'N/A',
            $driver->profile->address_longitude ?? 'N/A',
            $driver->profile->parking_address ?? 'N/A',
            $driver->profile->parking_latitude ?? 'N/A',
            $driver->profile->parking_longitude ?? 'N/A',
            $driver->profile->nationality ? $driver->profile->nationalityCountry->name : 'N/A',
            $driver->profile->national_id ?? 'N/A',
            $driver->license->license_number ?? 'N/A',
            $driver->license->issue_date ?? 'N/A',
            $driver->license->expiry_date ?? 'N/A',
            $this->formatPlateTypesForExport($driver->license?->plate_type),
            $this->formatLicenseClassesForExport($driver->license?->license_class),
            $driver->license->issuing_authority ?? 'N/A',
            is_null($driver->license?->is_valid) ? 'N/A' : ($driver->license->is_valid ? 'Yes' : 'No'),
            $driver->last_login_at ? $this->formatDateTime($driver->last_login_at) : 'Never',
            $driver->phone_verified_at ? $this->formatDateTime($driver->phone_verified_at) : 'Not Verified',
            $this->formatDateTime($driver->created_at),
            $this->formatDateTime($driver->updated_at),
        ];
    }

    private function formatPlateTypesForExport(mixed $plateTypes): string
    {
        $values = FormatsDriverLicenseFields::normalizePlateTypeInts($plateTypes);
        if ($values === []) {
            return 'N/A';
        }

        $labels = array_map(
            fn (int $type) => DriverLicensePlateType::from($type)->label(),
            $values
        );

        return implode(', ', $labels);
    }

    private function formatLicenseClassesForExport(mixed $licenseClasses): string
    {
        $values = FormatsDriverLicenseFields::formatLicenseClasses($licenseClasses);
        if ($values === []) {
            return 'N/A';
        }

        $labels = array_map(
            fn (int $class) => DriverLicenseClass::from($class)->label(),
            $values
        );

        return implode(', ', $labels);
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
            // Style the first row as bold
            1 => ['font' => ['bold' => true]],

            // Set background color for header; needs to match the number of headings
            'A1:W1' => [
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }
}
