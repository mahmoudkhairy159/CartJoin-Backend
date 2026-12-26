<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use Modules\Auth\App\Rules\StrongPasswordRule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ChangePasswordRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'old_password' => ['required', 'string'],
            'password' => ['bail', 'required', 'string', 'min:8', 'confirmed', new StrongPasswordRule],
        ];
    }
}
