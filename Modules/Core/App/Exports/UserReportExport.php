<?php

declare(strict_types=1);

namespace Modules\Core\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Modules\User\App\Repositories\UserRepository;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UserReportExport implements
    FromQuery,
    WithMapping,
    WithHeadings,
    WithColumnFormatting,
    ShouldAutoSize,
    WithStyles
{
    use FormatsExportDateTimeTrait;
    public function query()
    {
        $repository = app(UserRepository::class);
        $query = $repository->query()
            ->filter(request()->all())
            ->orderBy('id', 'desc');

        return $query;
    }

    public function headings(): array
    {
        return [
            'ID',
            'Name',
            'Email',
            'Status',
            'Blocked',
            'Created At',
            'Updated At',
            'Last Login At',
        ];
    }

    public function map($row): array
    {
        return [
            $row->id,
            $row->name,
            $row->email,
            $row->status ? 'active' : 'inactive',
            $row->blocked ? 'Yes' : 'No',
            $this->formatDateTime($row->created_at),
            $this->formatDateTime($row->updated_at),
            $row->last_login_at ? $this->formatDateTime($row->last_login_at) : 'N/A',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'I' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'J' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'K' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'L' => NumberFormat::FORMAT_DATE_DDMMYYYY,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
