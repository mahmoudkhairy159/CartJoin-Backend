<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateFcmTokenRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'device_id' => ['nullable', 'string'],
        ];
    }
}
