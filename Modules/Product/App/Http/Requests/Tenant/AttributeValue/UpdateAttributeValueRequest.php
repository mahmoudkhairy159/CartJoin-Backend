<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\AttributeValue;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateAttributeValueRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'string', 'max:255'],
            'value' => ['sometimes', 'string', 'max:255'],
            'color_hex' => ['nullable', 'string', 'max:7'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
