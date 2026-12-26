<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListCategoriesRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'parentId' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
