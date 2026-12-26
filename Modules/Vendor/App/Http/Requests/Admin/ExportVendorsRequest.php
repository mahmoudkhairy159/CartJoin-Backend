<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportVendorsRequest extends ExportFilterRequest
{
    protected const FLAGS = ['isActive'];
    protected const DATE_RANGE = 'dateRange';
}
