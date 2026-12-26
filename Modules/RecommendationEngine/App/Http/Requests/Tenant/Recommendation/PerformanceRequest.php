<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

final class PerformanceRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            'rail' => ['nullable', 'integer', Rule::enum(RecommendationRail::class)],
            'days' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function rail(): ?RecommendationRail
    {
        $rail = $this->validated('rail');

        return $rail === null ? null : RecommendationRail::from((int) $rail);
    }
}
