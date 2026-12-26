<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Vendor\Commission;

use Modules\Commission\App\Http\Requests\CommissionListRequest;

final class ListCommissionsRequest extends CommissionListRequest
{
    protected const GUARD = 'vendor-api';
}
