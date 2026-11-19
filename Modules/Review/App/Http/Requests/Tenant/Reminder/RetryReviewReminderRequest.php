<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Tenant\Reminder;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RetryReviewReminderRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500'], 'tenant_id' => ['prohibited'], 'user_id' => ['prohibited'],
            'deadline_at' => ['prohibited'], 'attempts' => ['prohibited'], 'channel' => ['prohibited']];
    }
}
