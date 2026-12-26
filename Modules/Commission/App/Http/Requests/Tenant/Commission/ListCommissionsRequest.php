<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\Commission;

use Modules\Commission\App\Http\Requests\CommissionListRequest;

final class ListCommissionsRequest extends CommissionListRequest
{
    protected const GUARD = 'tenant-api';
}
