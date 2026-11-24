<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ApplicationCorrectionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['reference' => ['required', 'uuid'], 'phone' => ['required', 'string', 'regex:/^\+?\d{10,15}$/'],
            'challenge_id' => ['required', 'uuid'], 'code' => ['required', 'digits:6'],
            'business_name' => ['required', 'string', 'min:3', 'max:255'], 'owner_name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'], 'accept_offer_id' => ['nullable', 'integer', 'min:1'], 'tenant_id' => ['prohibited']];
    }
}
