<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StaffPriceListPreviewRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'customer_id' => ['required', 'integer', 'min:1'],
            'variant_id' => ['required', 'integer', 'min:1'],
            'version_id' => ['nullable', 'integer', 'min:1'],
            'channel_id' => ['nullable', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'between:1,1000'],
            'evaluated_at' => ['nullable', 'string', 'max:40', 'date'],
        ];
    }
}
