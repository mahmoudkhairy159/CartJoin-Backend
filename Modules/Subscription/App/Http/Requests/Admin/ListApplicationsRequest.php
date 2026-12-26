<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Http\Requests\SubscriptionPageRequest;

final class ListApplicationsRequest extends SubscriptionPageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'status' => ['nullable', 'integer', Rule::in(ApplicationStatus::getValues())]];
    }
}
