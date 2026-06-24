<?php

declare(strict_types=1);

namespace Modules\Core\App\Exports;

use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Core\App\Repositories\ContactMessageRepository;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ContactMessageReportExport extends BaseExportFile implements WithColumnFormatting
{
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
