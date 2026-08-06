<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;

class StoreExclusionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // tenant_id is intentionally omitted — stamped from the guard (Banner convention).
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'scope' => ['required', 'integer', 'in:'.implode(',', RecommendationExclusionScope::values())],
        ];
    }
}
