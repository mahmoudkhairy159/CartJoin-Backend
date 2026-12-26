<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Requests\User\Recommendation;

use Illuminate\Validation\Rule;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;

final class RelatedProductsRequest extends BrowseRailRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'placement' => ['nullable', 'integer', Rule::enum(RecommendationPlacement::class)],
        ];
    }

    public function placement(): ?RecommendationPlacement
    {
        $placement = $this->validated('placement');

        return $placement === null ? null : RecommendationPlacement::from((int) $placement);
    }
}
