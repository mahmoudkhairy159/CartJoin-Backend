<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation;

use Illuminate\Support\Arr;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListCurationRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['page', 'per_page']);
    }
}
