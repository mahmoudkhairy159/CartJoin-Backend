<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ConfirmPhoneChangeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'challenge_id' => ['required', 'uuid'],
            'current_password' => ['required', 'string', 'max:128'],
            'code' => ['required', 'string', 'digits:6'],
        ];
    }
}
