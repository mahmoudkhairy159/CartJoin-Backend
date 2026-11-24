<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;

class SendNotificationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'audience_mode' => ['required', Rule::in(['all', 'selected', 'segment'])],
            'purpose' => ['required', Rule::in(['operational', 'offers'])],
            'user_ids' => ['exclude_unless:audience_mode,selected', 'required', 'array', 'min:1', 'max:500'],
            'user_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'segment_id' => ['exclude_unless:audience_mode,segment', 'required', 'integer', 'min:1'],
            'user_type' => ['required', 'integer', Rule::in(NotificationUserType::getValues())],
            'title' => ['nullable', 'required_without:translations', 'string', 'max:255'],
            'message' => ['nullable', 'required_without:translations', 'string', 'max:5000'],
            'channels' => ['required', 'array', 'min:1', 'max:4'],
            'channels.*' => ['required', 'distinct', Rule::in(['database', 'email', 'sms', 'fcm'])],
            'type' => ['sometimes', 'string', Rule::enum(NotificationType::class)],
            'data' => ['sometimes', 'array:url'],
            'data.url' => ['nullable', 'string', 'max:512', 'regex:~^/(?!/)[a-zA-Z0-9/_?=&.%#-]*$~'],
            'translations' => ['nullable', 'array:en,ar', 'min:1'],
            'translations.*' => ['required', 'array:title,message'],
            'translations.*.title' => ['required', 'string', 'max:255'],
            'translations.*.message' => ['required', 'string', 'max:5000'],
            'tenant_id' => ['prohibited'],
            'to' => ['prohibited'],
            'user_id' => ['prohibited'],
        ];
    }
}
