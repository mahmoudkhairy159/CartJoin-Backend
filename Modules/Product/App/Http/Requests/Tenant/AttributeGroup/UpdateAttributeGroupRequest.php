<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\AttributeGroup;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateAttributeGroupRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
