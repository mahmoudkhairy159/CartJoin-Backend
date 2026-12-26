<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Vendor\Review;

use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Http\Requests\ReviewFiltersRequest;

final class ListVendorReviewsRequest extends ReviewFiltersRequest
{
    public function rules(): array
    {
        return [
            ...$this->listRules(),
            'status' => ['nullable', 'integer', Rule::enum(ReviewStatus::class)],
            'productId' => ['nullable', 'integer', 'min:1'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'isVerifiedPurchase' => ['nullable', 'boolean'],
            'hasResponse' => ['nullable', 'boolean'],
            ...ListDateRange::rules(),
        ];
    }
}
