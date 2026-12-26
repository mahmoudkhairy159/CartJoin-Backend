<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportUsersRequest extends ExportFilterRequest
{
    protected const FLAGS = ['isActive', 'blocked', 'verified'];
    protected const DATE_RANGE = 'createdBetween';
}
