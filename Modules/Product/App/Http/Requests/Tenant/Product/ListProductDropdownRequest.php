<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListProductDropdownRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'productIds' => ['sometimes', 'required', 'array', 'list', 'min:1', 'max:12', 'prohibits:page'],
            'productIds.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }
}
