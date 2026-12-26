<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportCategoriesRequest extends ExportFilterRequest
{
    protected const IDS = ['tenantId', 'parentId', 'excludeSubtreeId'];
    protected const FLAGS = ['isActive', 'active', 'status'];
    protected const DATE_RANGE = 'dateRange';
}
