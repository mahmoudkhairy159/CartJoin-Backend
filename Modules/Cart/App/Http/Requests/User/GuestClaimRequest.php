<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class GuestClaimRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'digits:6'],
            'password' => ['nullable', 'string', 'min:10', 'max:128', 'confirmed'],
        ];
    }
}
