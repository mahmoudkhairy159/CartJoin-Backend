<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

abstract class VendorStaffExportRequest extends ExportFilterRequest
{
    protected const IDS = ['roleId'];
    protected const FLAGS = ['isActive', 'isOwner'];
    protected const DATE_RANGE = 'dateRange';
}
