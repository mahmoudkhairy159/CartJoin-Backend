<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Tenant\Review;

use Illuminate\Validation\Rule;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Http\Requests\ReviewFiltersRequest;

final class ListTenantQuestionsRequest extends ReviewFiltersRequest
{
    public function rules(): array
    {
        return [
            ...$this->moderationRules(),
            'status' => ['nullable', 'integer', Rule::enum(ProductQuestionStatus::class)],
            'hasAnswer' => ['nullable', 'boolean'],
        ];
    }
}
