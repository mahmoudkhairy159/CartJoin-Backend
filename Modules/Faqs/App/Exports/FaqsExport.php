<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Faqs\App\Repositories\FaqRepository;

class FaqsExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(FaqRepository::class)
            ->getAll($this->filters, ['translations', 'faqCategory.translations']);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Category',
            'English Question',
            'Arabic Question',
            'English Answer',
            'Arabic Answer',
            'Sort Order',
            'Status',
            'Created At',
            'Updated At',
        ];
    }

    public function map($faq): array
    {
        return [
            $faq->id,
            $faq->tenant_id,
            $faq->faqCategory?->name ?? 'N/A',
            $faq->translate('en')?->question ?? 'N/A',
            $faq->translate('ar')?->question ?? 'N/A',
            $faq->translate('en')?->answer ?? 'N/A',
            $faq->translate('ar')?->answer ?? 'N/A',
            $faq->sort_order,
            $faq->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($faq->created_at),
            $this->formatDateTime($faq->updated_at),
        ];
    }
}
