<?php

declare(strict_types=1);

namespace Modules\Tax\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportTaxesRequest extends ExportFilterRequest
{
    protected const IDS = ['tenantId', 'countryId'];
    protected const FLAGS = ['isActive'];
    protected const DATE_RANGE = 'dateRange';
}
