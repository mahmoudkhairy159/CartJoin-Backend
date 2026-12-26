<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\ProductImage;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ReorderProductImagesRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'list'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function orderedIds(): array
    {
        return array_map('intval', $this->validated('ids'));
    }
}
