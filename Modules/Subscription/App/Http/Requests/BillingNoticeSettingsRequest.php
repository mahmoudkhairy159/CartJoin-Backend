<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Subscription\App\Enums\BillingNoticeMode;

final class BillingNoticeSettingsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'mode' => ['required', 'integer', Rule::enum(BillingNoticeMode::class)],
            'delegate_ids' => ['present', 'array', 'list', 'max:100'],
            'delegate_ids.*' => ['integer', 'min:1', 'distinct'],
            'tenant_id' => ['prohibited'],
        ];
    }
}
