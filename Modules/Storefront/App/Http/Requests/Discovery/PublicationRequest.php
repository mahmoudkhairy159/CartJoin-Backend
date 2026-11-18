<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Discovery;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Storefront\App\Support\DiscoveryOrigin;

final class PublicationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['opted_in' => ['required', 'boolean'], 'tenant_id' => ['prohibited'],
            'storefront_url' => ['sometimes', 'required', 'string', 'max:500', 'url:http,https',
                function ($attribute, $value, $fail): void {
                    if (! DiscoveryOrigin::allows($value)) {
                        $fail(__('storefront::app.discovery.invalid-url'));
                    }
                }]];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
