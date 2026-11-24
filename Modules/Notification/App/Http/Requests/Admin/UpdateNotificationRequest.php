<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Notification\App\Models\Notification;

class UpdateNotificationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'topic_id' => ['sometimes', 'nullable', 'integer', 'exists:notification_topics,id'],
            'type' => ['sometimes', 'string', 'max:191', Rule::notIn([
                Notification::PRIVATE_BILLING_TYPE, Notification::PRIVATE_ORDER_DRAFT_TYPE, Notification::PRIVATE_REVIEW_INVITATION_TYPE, Notification::PRIVATE_SUPPORT_TYPE,
            ])],
            'channel' => ['sometimes', 'string', Rule::in(['database', 'email', 'sms', 'fcm'])],
            'status' => ['sometimes', 'string', Rule::in(['pending', 'sent', 'failed'])],
            'data' => ['sometimes', 'array'],
            'translations' => ['sometimes', 'array'],
            'translations.*' => ['required', 'array'],
            'translations.*.title' => ['required', 'string', 'max:255'],
            'translations.*.message' => ['required', 'string'],
        ];
    }
}
