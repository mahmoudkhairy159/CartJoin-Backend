<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class NotificationAudienceSegmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'criteria' => ['required', 'array:language,purchased_last_days', 'min:1'],
            'criteria.language' => ['sometimes', Rule::in(['ar', 'en'])],
            'criteria.purchased_last_days' => ['sometimes', 'integer', 'between:1,365'],
            'tenant_id' => ['prohibited'],
        ];
    }
}
