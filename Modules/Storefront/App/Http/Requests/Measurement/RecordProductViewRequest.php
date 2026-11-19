<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Measurement;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RecordProductViewRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['event_id' => ['required', 'uuid'], 'tenant_id' => ['prohibited'], 'vendor_id' => ['prohibited'], 'user_id' => ['prohibited'], 'occurred_at' => ['prohibited'], 'is_test' => ['prohibited']];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
