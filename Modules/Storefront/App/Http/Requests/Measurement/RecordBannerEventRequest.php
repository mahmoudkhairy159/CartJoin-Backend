<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Measurement;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RecordBannerEventRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'view_id' => ['required', 'uuid'],
            'placement' => ['required', 'string', Rule::in(BannerPlacement::keys())],
            'event' => ['required', 'string', Rule::in(['impression', 'click'])],
            'tenant_id' => ['prohibited'],
            'journey_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'occurred_at' => ['prohibited'],
            'is_test' => ['prohibited'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
