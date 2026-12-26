<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Vendor\OrderReturn;

use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\OrderReturn\App\Enums\ReturnStatus;

final class ListVendorReturnsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['sometimes', 'integer', Rule::enum(ReturnStatus::class)],
            'orderId' => ['sometimes', 'integer', 'min:1'],
            ...ListDateRange::rules(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [static fn (Validator $validator) => ListDateRange::validate($validator)];
    }
}
