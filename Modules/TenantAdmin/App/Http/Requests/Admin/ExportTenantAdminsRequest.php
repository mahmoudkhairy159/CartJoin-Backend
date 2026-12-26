<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportTenantAdminsRequest extends ExportFilterRequest
{
    protected const IDS = ['roleId', 'tenantId'];
    protected const FLAGS = ['isActive', 'blocked', 'deletedByUser'];
}
