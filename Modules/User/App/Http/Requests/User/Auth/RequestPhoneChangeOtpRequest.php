<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\Auth;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class RequestPhoneChangeOtpRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'phone' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (PhoneNormalizer::normalizePhone($value) === null) {
                        $fail('The provided phone number is invalid.');
                    }
                },
            ],
        ];
    }
}
