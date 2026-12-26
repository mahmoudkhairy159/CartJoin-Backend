<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportFaqsRequest extends ExportFilterRequest
{
    protected const IDS = ['tenantId', 'faqCategoryId'];
    protected const FLAGS = ['isActive', 'active', 'status'];
    protected const DATE_RANGE = 'dateRange';

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'localizedSearch' => ['nullable', 'string', 'max:500'],
        ];
    }
}
