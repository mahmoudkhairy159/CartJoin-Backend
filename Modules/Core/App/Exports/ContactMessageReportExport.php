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
use Modules\Core\App\Repositories\ContactMessageRepository;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ContactMessageReportExport implements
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
        $repository = app(ContactMessageRepository::class);
        $query = $repository->query()
            ->filter(request()->all())
            ->orderBy('id', 'desc');

        return $query;
    }

    public function headings(): array
    {
        return [
            'ID',
            'Email',
            'Phone',
            'Name',
            'User ID',
            'Message',
            'Feedback',
            'Status',
            'Created At',
            'Updated At',
        ];
    }

    public function map($row): array
    {
        return [
            $row->id,
            $row->email,
            $row->phone,
            $row->name,
            $row->user_id,
            $row->message,
            $row->feedback,
            $row->status,
            $this->formatDateTime($row->created_at),
            $this->formatDateTime($row->updated_at),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'I' => NumberFormat::FORMAT_DATE_DDMMYYYY,
            'J' => NumberFormat::FORMAT_DATE_DDMMYYYY,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
