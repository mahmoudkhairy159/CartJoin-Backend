<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserNotificationSettingsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [
            'app_updates' => ['required', 'in:1,0'],
        ];

        return $rules;
    }
}
