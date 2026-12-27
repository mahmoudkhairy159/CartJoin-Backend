<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class RequestPhoneChangeOtpRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:128'],
            'phone' => [
                'bail',
                'required',
                'string',
                'max:30',
                function ($attribute, $value, $fail) {
                    if (PhoneNormalizer::normalizePhone($value) === null) {
                        $fail(__('auth::customer.invalid_phone'));
                    }
                },
            ],
        ];
    }
}
