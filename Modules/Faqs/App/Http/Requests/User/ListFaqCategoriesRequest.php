<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListFaqCategoriesRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return array_intersect_key(parent::rules(), ['page' => true, 'per_page' => true]);
    }
}
