<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Platform;

use Modules\Auth\App\Rules\StrongPasswordRule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RegisterCustomerRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'digits:6'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed', new StrongPasswordRule],
            'tenant_id' => ['prohibited'],
            'email' => ['prohibited'],
            'phone' => ['prohibited'],
        ];
    }
}
