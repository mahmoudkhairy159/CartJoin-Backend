<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\UserGroup;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class PreviewCustomerSegmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'minimum_orders' => ['required', 'integer', 'min:1', 'max:10000'],
            'minimum_net_spend' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
            'expected_revision' => ['sometimes', 'required', 'integer', 'min:0'],
        ];
    }
}
