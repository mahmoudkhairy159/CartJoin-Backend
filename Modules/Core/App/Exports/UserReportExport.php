<?php

declare(strict_types=1);

namespace Modules\Core\App\Exports;

use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\User\App\Repositories\UserRepository;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UserReportExport extends BaseExportFile implements WithColumnFormatting
{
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
            $row->is_active ? 'active' : 'inactive',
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

    /**
     * Override base styles: report uses a plain bold header (no fill).
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
