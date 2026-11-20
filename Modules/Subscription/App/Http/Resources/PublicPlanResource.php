<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class PublicPlanResource extends PlanResource
{
    public function toArray(Request $request): array
    {
        // The public query only selects plans that can be acquired.
        return [...$this->catalogFields(), 'is_acquirable' => true];
    }

    protected function featureDetails(array $featureKeys): array
    {
        return array_map(fn (array $feature) => Arr::except($feature, 'audience'), parent::featureDetails($featureKeys));
    }
}
