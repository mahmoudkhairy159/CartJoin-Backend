<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;
use Modules\Coupon\App\Enums\CouponType;

abstract class CouponExportRequest extends ExportFilterRequest
{
    protected const FLAGS = ['isActive', 'active', 'firstOrderOnly', 'expired'];
    protected const DATE_RANGE = 'dateRange';

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'type' => ['nullable', Rule::enum(CouponType::class)],
            'valueRange' => ['sometimes', 'array', 'list', 'size:2'],
            'valueRange.*' => ['required', 'numeric'],
        ];
    }
}
