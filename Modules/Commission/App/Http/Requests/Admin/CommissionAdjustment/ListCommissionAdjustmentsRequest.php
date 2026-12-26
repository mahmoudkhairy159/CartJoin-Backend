<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Admin\CommissionAdjustment;

use Modules\Commission\App\Http\Requests\AdjustmentListRequest;

final class ListCommissionAdjustmentsRequest extends AdjustmentListRequest
{
    protected const GUARD = 'admin-api';
}
