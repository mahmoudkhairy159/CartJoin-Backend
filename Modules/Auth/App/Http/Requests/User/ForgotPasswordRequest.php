<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ForgotPasswordRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'identity' => [
                'required',
                'string',
                'max:254',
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
