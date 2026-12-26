<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests\Admin;

use Modules\Subscription\App\Http\Requests\PlanListRequest;

final class ListPlansRequest extends PlanListRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'acquirable' => ['sometimes', 'boolean']];
    }
}
