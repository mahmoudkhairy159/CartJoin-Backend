<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Admin\Review;

use Modules\Review\App\Http\Requests\ReviewFiltersRequest;

final class ListAdminReviewsRequest extends ReviewFiltersRequest
{
    public function rules(): array
    {
        return [
            ...$this->staffReviewRules(),
            'tenantId' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
