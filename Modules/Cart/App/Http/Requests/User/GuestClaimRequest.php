<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class GuestClaimRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'invoice_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'code' => ['required', 'digits:6'],
            'password' => ['nullable', 'string', 'min:10', 'max:128', 'confirmed'],
        ];
    }
}
