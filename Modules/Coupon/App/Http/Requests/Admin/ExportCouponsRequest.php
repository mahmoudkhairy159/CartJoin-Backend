<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Requests\Admin;

use Modules\Coupon\App\Http\Requests\CouponExportRequest;

final class ExportCouponsRequest extends CouponExportRequest
{
    protected const IDS = ['tenantId'];
}
