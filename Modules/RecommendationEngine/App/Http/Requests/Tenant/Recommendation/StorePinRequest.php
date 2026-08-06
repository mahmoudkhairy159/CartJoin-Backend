<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;

class StorePinRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'related_product_id' => ['required', 'integer', 'exists:products,id', 'different:product_id'],
            'placement' => ['nullable', 'integer', 'in:'.implode(',', RecommendationPlacement::values())],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
