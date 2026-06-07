<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Modules\Driver\App\Enums\DriverStatus;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Regenerates public/import-templates/import-drivers.xlsx from scratch.
 *
 * Visual design matches other import templates (e.g. import-users.xlsx):
 *  - Yellow header (FFF2CC) for required columns
 *  - Green header (E2EFDA) for optional columns
 *  - Black bold Calibri 10 header text, centered
 *  - Red-triangle cell comments on row 1 (not data-validation hovers on data rows)
 */
final class DriverImportTemplateGenerator
{
    private const SHEET_NAME = 'drivers';

    /** Required column header fill (matches import-users.xlsx). */
    private const REQUIRED_HEADER_FILL = 'FFF2CC';

    /** Optional column header fill (matches import-users.xlsx). */
    private const OPTIONAL_HEADER_FILL = 'E2EFDA';

    /**
     * Column order matches ProcessesDriverImportRows::normalizeRowData().
     *
     * Each row: [header, kind, hover_title, hover_text, list_values_or_null]
     *
     * Kinds drive both width and validation hints.
     */
    private array $columns;

    /** @var list<array<string,mixed>> */
    private array $examples;

    public function __construct()
    {
        $this->columns = $this->buildColumns();
        $this->examples = $this->buildExamples();
    }

    public function run(): string
    {
        $targetPath = __DIR__.'/../public/import-templates/import-drivers.xlsx';
        $dir = dirname($targetPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET_NAME);

        $this->writeHeaders($sheet);
        $this->writeExampleRows($sheet);
        $this->styleHeaders($sheet);
        $this->applyHeaderComments($sheet);
        $this->applySheetUx($sheet);

        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($targetPath);

        return $targetPath;
    }

    private function writeHeaders(Worksheet $sheet): void
    {
        foreach ($this->columns as $idx => $col) {
            $cell = Coordinate::stringFromColumnIndex($idx + 1).'1';
            $sheet->setCellValue($cell, $col['header']);
        }
    }

    private function writeExampleRows(Worksheet $sheet): void
    {
        foreach ($this->examples as $rowIdx => $row) {
            $rowNumber = $rowIdx + 2;
            foreach ($this->columns as $colIdx => $col) {
                $cell = Coordinate::stringFromColumnIndex($colIdx + 1).$rowNumber;
                $value = $row[$col['header']] ?? '';
                if ($value === '' || $value === null) {
                    continue;
                }
                // Strings that look numeric (license/national IDs) must be stored
                // as text so Excel does not turn them into scientific notation.
                if (in_array($col['header'], ['phone', 'emergency_contact', 'alternate_number', 'national_id', 'license_number'], true)) {
                    $sheet->setCellValueExplicit($cell, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);

                    continue;
                }
                $sheet->setCellValue($cell, $value);
            }
        }
    }

    private function styleHeaders(Worksheet $sheet): void
    {
        $sheet->getRowDimension(1)->setRowHeight(25.95);

        foreach ($this->columns as $idx => $col) {
            $cell = Coordinate::stringFromColumnIndex($idx + 1).'1';
            $fill = ($col['required'] ?? false)
                ? self::REQUIRED_HEADER_FILL
                : self::OPTIONAL_HEADER_FILL;

            $sheet->getStyle($cell)->applyFromArray([
                'font' => [
                    'bold' => true,
                    'name' => 'Calibri',
                    'size' => 10,
                    'color' => ['rgb' => '000000'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => false,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $fill],
                ],
            ]);

            $width = $col['width'] ?? 18;
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($idx + 1))->setWidth((float) $width);
        }
    }

    private function applyHeaderComments(Worksheet $sheet): void
    {
        foreach ($this->columns as $idx => $col) {
            $cell = Coordinate::stringFromColumnIndex($idx + 1).'1';
            $commentText = (string) ($col['comment'] ?? '');

            if ($commentText === '') {
                continue;
            }

            $comment = $sheet->getComment($cell);
            $comment->getText()->createTextRun($commentText);
            $comment->setWidth('200pt');
            $comment->setHeight('80pt');
        }
    }

    private function applySheetUx(Worksheet $sheet): void
    {
        $sheet->freezePane('A2');
    }

    /**
     * Builds the canonical column definitions for the template.
     *
     * @return list<array<string,mixed>>
     */
    private function buildColumns(): array
    {
        $licenseClassComment = $this->enumComment('DriverLicenseClass', true, [
            1 => 'OLD (First Class License)',
            2 => 'OLD (Second Class License)',
            3 => 'OLD (Third Class License)',
            4 => 'OLD (Private Class License)',
            5 => 'A (Motorcycles)',
            6 => 'A1 (Motorcycles ≤125CC)',
            7 => 'B (Private vehicles)',
            8 => 'B1 (Three-wheeled vehicles)',
            9 => 'C (Trucks)',
            10 => 'C1 (Pickup ≤4000kg)',
            11 => 'D (Buses)',
            12 => 'D1 (Microbus ≤26 pax)',
            13 => 'BE (Private + large trailer)',
            14 => 'C1E (Pickup + trailer)',
            15 => 'CE (Pickup + container)',
            16 => 'DE (Buses + trailer)',
        ], 'Comma-separated integers. Example: 5 or 5,7');

        $plateTypeComment = $this->enumComment('DriverLicensePlateType', true, [
            1 => 'Hiace',
            2 => 'Coaster',
            3 => '50-Seat Bus',
            4 => 'Private Vehicles',
            5 => 'Trucks',
        ], 'Comma-separated integers. Example: 2 or 2,4');

        return [
            [
                'header' => 'name', 'required' => true, 'width' => 22,
                'comment' => 'Required. Full name. Letters and spaces only. Length 3-100.',
            ],
            [
                'header' => 'email', 'required' => true, 'width' => 28,
                'comment' => 'Required. Unique email address.',
            ],
            [
                'header' => 'phone', 'required' => true, 'width' => 18,
                'comment' => "Required. E.164 format: +{country}{number}.\nExample: +966500000000",
            ],
            [
                'header' => 'password', 'required' => false, 'width' => 18,
                'comment' => "Optional. Min 8 chars with upper, lower, digit, symbol.\nLeave empty to use default password.",
            ],
            [
                'header' => 'status', 'required' => true, 'width' => 10,
                'comment' => "Required. Integer:\n  ".DriverStatus::ACTIVE->value.' = Active'."\n  ".DriverStatus::INACTIVE->value.' = Inactive',
            ],
            [
                'header' => 'blocked', 'required' => true, 'width' => 10,
                'comment' => "Required. Integer:\n  0 = Not blocked\n  1 = Blocked",
            ],
            [
                'header' => 'preferable_language', 'required' => false, 'width' => 18,
                'comment' => 'Optional. Locale code: en or ar.',
            ],
            [
                'header' => 'bio', 'required' => false, 'width' => 30,
                'comment' => 'Optional. If filled, length 50-500.',
            ],
            [
                'header' => 'address', 'required' => false, 'width' => 28,
                'comment' => 'Optional. Free-text address. Length 5-500 if provided.',
            ],
            [
                'header' => 'address_latitude', 'required' => false, 'width' => 16,
                'comment' => 'Optional. GPS latitude (-90 to 90).',
            ],
            [
                'header' => 'address_longitude', 'required' => false, 'width' => 16,
                'comment' => 'Optional. GPS longitude (-180 to 180).',
            ],
            [
                'header' => 'parking_address', 'required' => true, 'width' => 28,
                'comment' => 'Required. Parking address. Length 5-255.',
            ],
            [
                'header' => 'parking_latitude', 'required' => true, 'width' => 16,
                'comment' => 'Required. GPS latitude (-90 to 90).',
            ],
            [
                'header' => 'parking_longitude', 'required' => true, 'width' => 16,
                'comment' => 'Required. GPS longitude (-180 to 180).',
            ],
            [
                'header' => 'nationality', 'required' => true, 'width' => 14,
                'comment' => 'Required. Integer ID of the country (countries table).',
            ],
            [
                'header' => 'national_id', 'required' => true, 'width' => 20,
                'comment' => 'Required. National ID. Exactly 14 or 16 digits. Unique.',
            ],
            [
                'header' => 'birthday', 'required' => true, 'width' => 14,
                'comment' => 'Required. Date YYYY-MM-DD. Driver must be 18+ years old.',
            ],
            [
                'header' => 'emergency_contact', 'required' => true, 'width' => 18,
                'comment' => "Required. 8-15 digits. Optional leading +.\nExample: +966509876543",
            ],
            [
                'header' => 'alternate_number', 'required' => true, 'width' => 18,
                'comment' => "Required. 8-15 digits. Optional leading +.\nExample: +966501112233",
            ],
            [
                'header' => 'home_area', 'required' => true, 'width' => 12,
                'comment' => 'Required. Integer ID of the city (cities table).',
            ],
            [
                'header' => 'license_number', 'required' => true, 'width' => 20,
                'comment' => 'Required. License number. 14 to 16 digits. Unique.',
            ],
            [
                'header' => 'issue_date', 'required' => true, 'width' => 14,
                'comment' => 'Required. Date YYYY-MM-DD. Must be in the past.',
            ],
            [
                'header' => 'expiry_date', 'required' => true, 'width' => 14,
                'comment' => 'Required. Date YYYY-MM-DD. Must be future and after issue_date.',
            ],
            [
                'header' => 'class', 'required' => true, 'width' => 12,
                'comment' => $licenseClassComment,
            ],
            [
                'header' => 'plate_type', 'required' => true, 'width' => 14,
                'comment' => $plateTypeComment,
            ],
            [
                'header' => 'authority', 'required' => true, 'width' => 22,
                'comment' => 'Required. Issuing authority. Letters, digits and spaces only.',
            ],
        ];
    }

    /**
     * @param  array<int, string>  $valueLabels
     */
    private function enumComment(string $enumName, bool $required, array $valueLabels, ?string $suffix = null): string
    {
        $lines = ($required ? 'Required.' : 'Optional.')." Enum {$enumName} (integer):";
        if ($suffix !== null) {
            $lines .= ' '.$suffix;
        }
        $lines .= "\n";
        foreach ($valueLabels as $value => $label) {
            $lines .= "  {$value} = {$label}\n";
        }

        return rtrim($lines);
    }

    /** @return list<array<string,mixed>> */
    private function buildExamples(): array
    {
        // All examples satisfy importer validation:
        //  - phones 10-15 digits, national_id 14 digits, license_number 14 digits
        //  - issue_date in past, expiry_date in future and after issue_date
        //  - birthday >= 18 years
        //  - class in 1..16, plate_type in 1..5 (CSV supported)
        return [
            [
                'name' => 'Khalid AlMutairi',
                'email' => 'khalid.driver@alouf.sa',
                'phone' => '+966501111111',
                'password' => '',
                'status' => 1,
                'blocked' => 0,
                'preferable_language' => 'ar',
                'bio' => '',
                'address' => 'Al-Olaya, Riyadh',
                'address_latitude' => 24.6877,
                'address_longitude' => 46.6804,
                'parking_address' => 'Parking Lot A, Olaya',
                'parking_latitude' => 24.69,
                'parking_longitude' => 46.682,
                'nationality' => 65,
                'national_id' => '10123415111178',
                'birthday' => '1988-03-12',
                'emergency_contact' => '+966509876543',
                'alternate_number' => '+966501112233',
                'home_area' => 1,
                'license_number' => '12345678912345',
                'issue_date' => '2020-01-15',
                'expiry_date' => '2030-01-15',
                'class' => '4,7',
                'plate_type' => '1,2',
                'authority' => 'Riyadh Traffic Dept',
            ],
            [
                'name' => 'Saeed AlQahtani',
                'email' => 'saeed.driver@alouf.sa',
                'phone' => '+966502222222',
                'password' => '',
                'status' => 1,
                'blocked' => 0,
                'preferable_language' => 'ar',
                'bio' => '',
                'address' => 'Al-Malaz, Riyadh',
                'address_latitude' => 24.7005,
                'address_longitude' => 46.734,
                'parking_address' => 'Parking Lot B, Malaz',
                'parking_latitude' => 24.702,
                'parking_longitude' => 46.736,
                'nationality' => 65,
                'national_id' => '10234567111119',
                'birthday' => '1990-07-25',
                'emergency_contact' => '+966508765432',
                'alternate_number' => '+966502223344',
                'home_area' => 3,
                'license_number' => '23456789123456',
                'issue_date' => '2021-06-20',
                'expiry_date' => '2031-06-20',
                'class' => '3,9',
                'plate_type' => '3,5',
                'authority' => 'Riyadh Traffic Dept',
            ],
            [
                'name' => 'Omar AlHarbi',
                'email' => 'omar.driver@alouf.sa',
                'phone' => '+966503333333',
                'password' => '',
                'status' => 1,
                'blocked' => 0,
                'preferable_language' => 'en',
                'bio' => '',
                'address' => 'Al-Nakheel, Riyadh',
                'address_latitude' => 24.7588,
                'address_longitude' => 46.6388,
                'parking_address' => 'Parking Lot C, Nakheel',
                'parking_latitude' => 24.76,
                'parking_longitude' => 46.64,
                'nationality' => 65,
                'national_id' => '10345678111110',
                'birthday' => '1985-11-02',
                'emergency_contact' => '+966507654321',
                'alternate_number' => '+966503334455',
                'home_area' => 5,
                'license_number' => '34567891234567',
                'issue_date' => '2019-09-10',
                'expiry_date' => '2029-09-10',
                'class' => '1,11',
                'plate_type' => '2,3',
                'authority' => 'Riyadh Traffic Dept',
            ],
        ];
    }
}

$generator = new DriverImportTemplateGenerator;
$path = $generator->run();

echo "Regenerated: {$path}\n";
