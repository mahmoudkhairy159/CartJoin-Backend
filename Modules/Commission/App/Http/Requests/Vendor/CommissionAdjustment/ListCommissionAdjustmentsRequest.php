<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Vendor\CommissionAdjustment;

use Modules\Commission\App\Http\Requests\AdjustmentListRequest;

final class ListCommissionAdjustmentsRequest extends AdjustmentListRequest
{
    protected const GUARD = 'vendor-api';
}
