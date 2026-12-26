<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests;

use App\Support\FilterKeys;
use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;

abstract class ReturnFiltersRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return FilterKeys::normalize($this->query());
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'orderId' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'integer', Rule::enum(ReturnStatus::class)],
            'refundMethod' => ['nullable', 'integer', Rule::enum(ReturnRefundMethod::class)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            ...ListDateRange::rules(),
        ];
    }

    public function after(): array
    {
        return [ListDateRange::validate(...)];
    }
}
