<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ResetPasswordRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'identity' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $identity = trim((string) $value);

                    if (filter_var($identity, FILTER_VALIDATE_EMAIL)) {
                        return;
                    }

                    $normalized = PhoneNormalizer::normalizePhone($identity);
                    if ($normalized === null) {
                        $fail('The provided phone number is invalid.');
                    }
                },
            ],
            'password' => ['required', 'confirmed', 'min:6'],
            'code'     => ['required', 'alpha_num'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('identity')) {
            return;
        }

        if ($this->has('phone')) {
            $this->merge(['identity' => $this->input('phone')]);
        }
    }
}
