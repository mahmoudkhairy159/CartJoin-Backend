<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateCredentialsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // Free-form credentials payload (api_key, api_secret, account_number, ...).
            'credentials' => ['required', 'array'],
            'credentials.*' => ['required', 'string'],
        ];
    }
}
