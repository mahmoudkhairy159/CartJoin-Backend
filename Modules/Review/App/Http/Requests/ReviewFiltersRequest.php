<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests;

use App\Support\FilterKeys;
use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Review\App\Enums\ReviewStatus;

abstract class ReviewFiltersRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        $filters = FilterKeys::normalize($this->query());
        foreach (['hasPhotos', 'isVerifiedPurchase', 'hasResponse', 'hasAnswer'] as $key) {
            if (in_array($filters[$key] ?? null, ['true', 'false'], true)) {
                $filters[$key] = $filters[$key] === 'true' ? '1' : '0';
            }
        }

        return $filters;
    }

    protected function listRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    protected function ratingRules(): array
    {
        return [
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'maximumRating' => ['nullable', 'integer', 'between:1,5'],
            'hasPhotos' => ['nullable', 'boolean'],
            'isVerifiedPurchase' => ['nullable', 'boolean'],
        ];
    }

    protected function moderationRules(): array
    {
        return [
            ...$this->listRules(),
            'productId' => ['nullable', 'integer', 'min:1'],
            'userId' => ['nullable', 'integer', 'min:1'],
            ...ListDateRange::rules(),
        ];
    }

    protected function staffReviewRules(): array
    {
        return [
            ...$this->moderationRules(),
            ...$this->ratingRules(),
            'status' => ['nullable', 'integer', Rule::enum(ReviewStatus::class)],
            'hasResponse' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [ListDateRange::validate(...)];
    }
}
