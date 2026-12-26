<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\User;

use Modules\Faqs\App\Http\Requests\FaqSearchRequest;

final class ListFaqsRequest extends FaqSearchRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'category_id' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
