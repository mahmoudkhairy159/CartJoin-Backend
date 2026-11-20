<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Admin\FeatureFlag;

use Illuminate\Http\Resources\Json\ResourceCollection;

class FeatureFlagCollection extends ResourceCollection
{
    public $collects = FeatureFlagResource::class;
}
