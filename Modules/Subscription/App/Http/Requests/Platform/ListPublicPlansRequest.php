<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests\Platform;

use Modules\Subscription\App\Http\Requests\PlanListRequest;

final class ListPublicPlansRequest extends PlanListRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'group_family' => ['sometimes', 'boolean']];
    }
}
