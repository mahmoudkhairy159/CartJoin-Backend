<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use App\Support\PhoneNormalizer;
use Modules\Auth\App\Rules\StrongPasswordRule;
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
            // SEC-008 — same policy as ChangePasswordRequest: recovery must
            // never persist a password authenticated change would reject.
            'password' => ['required', 'min:8', 'confirmed', new StrongPasswordRule],
            'code' => ['required', 'alpha_num'],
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
