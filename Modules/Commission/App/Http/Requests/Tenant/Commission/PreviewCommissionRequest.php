<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\Commission;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class PreviewCommissionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tax_amount' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'currency_id' => ['nullable', 'integer', 'min:1', 'exists:currencies,id'],
            'shipping_share' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'as_of' => ['nullable', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s\Z'],
        ];
    }
}
