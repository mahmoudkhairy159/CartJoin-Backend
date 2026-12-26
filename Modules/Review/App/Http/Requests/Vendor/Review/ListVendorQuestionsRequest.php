<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Vendor\Review;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Review\App\Enums\ProductQuestionStatus;

final class ListVendorQuestionsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['sometimes', 'integer', Rule::enum(ProductQuestionStatus::class)],
            'productId' => ['sometimes', 'integer', 'min:1'],
            'hasAnswer' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
