<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Tenant\Review;

use Modules\Review\App\Http\Requests\ReviewFiltersRequest;

final class ListTenantReviewsRequest extends ReviewFiltersRequest
{
    public function rules(): array
    {
        return $this->staffReviewRules();
    }
}
