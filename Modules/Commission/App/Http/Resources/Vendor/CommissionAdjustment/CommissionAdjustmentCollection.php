<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Vendor\CommissionAdjustment;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CommissionAdjustmentCollection extends ResourceCollection
{
    public $collects = CommissionAdjustmentResource::class;
}
