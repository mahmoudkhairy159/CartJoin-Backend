<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Requests\User\Recommendation;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

final class TrackRecommendationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'event' => ['sometimes', 'string', 'in:impression,click'],
            'rail' => ['sometimes', 'string', 'max:32'],
        ];
    }

    public function event(): string
    {
        return $this->validated('event', 'impression');
    }

    public function rail(): RecommendationRail
    {
        return RecommendationRail::fromTrackingKey($this->validated('rail', 'related'));
    }
}
