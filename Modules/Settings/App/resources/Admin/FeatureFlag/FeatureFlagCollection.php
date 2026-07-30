<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Admin\FeatureFlag;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class FeatureFlagCollection extends ResourceCollection
{
    public $collects = FeatureFlagResource::class;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'feature_flags' => $this->collection,
        ];
    }
}
