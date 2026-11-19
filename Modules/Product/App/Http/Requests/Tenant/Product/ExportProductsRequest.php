<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ExportProductsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'product_ids' => ['sometimes', 'required', 'array', 'list', 'min:1', 'max:100'],
            'product_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }
}
