<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateFcmTokenRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'device_id' => ['nullable', 'string'],
        ];
    }
}
