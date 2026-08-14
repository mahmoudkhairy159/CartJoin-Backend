<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserPreferencesRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'dark_mode' => ['required', 'boolean'],
        ];
    }
}
