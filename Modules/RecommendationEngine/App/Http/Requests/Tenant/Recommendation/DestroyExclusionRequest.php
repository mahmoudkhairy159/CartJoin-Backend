<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;

class DestroyExclusionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'scope' => ['required', 'integer', 'in:'.implode(',', RecommendationExclusionScope::values())],
        ];
    }
}
