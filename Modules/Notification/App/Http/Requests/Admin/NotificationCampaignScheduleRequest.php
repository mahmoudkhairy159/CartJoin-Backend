<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class NotificationCampaignScheduleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', 'after:now'],
        ];
    }
}
