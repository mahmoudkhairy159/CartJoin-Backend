<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class PublicApplicationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['business_name' => ['required', 'string', 'min:3', 'max:255'], 'owner_name' => ['required', 'string', 'min:3', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^\+?\d{10,15}$/'], 'email' => ['nullable', 'email', 'max:255'],
            'requested_mode' => ['required', 'integer', 'in:1,2'], 'plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'idempotency_key' => ['required', 'uuid'], 'tenant_id' => ['prohibited']];
    }
}
