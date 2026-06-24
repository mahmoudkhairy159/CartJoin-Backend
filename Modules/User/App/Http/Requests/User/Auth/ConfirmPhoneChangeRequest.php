<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\Auth;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ConfirmPhoneChangeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'alpha_num'],
        ];
    }
}
