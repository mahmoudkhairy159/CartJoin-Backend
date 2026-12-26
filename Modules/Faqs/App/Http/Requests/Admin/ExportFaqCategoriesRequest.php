<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportFaqCategoriesRequest extends ExportFilterRequest
{
    protected const IDS = ['tenantId'];
    protected const FLAGS = ['isActive', 'active', 'status'];
    protected const DATE_RANGE = 'dateRange';
}
