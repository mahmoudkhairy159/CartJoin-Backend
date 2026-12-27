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
                'bail',
                'required',
                'string',
                'max:254',
                static function (string $attribute, string $value, \Closure $fail): void {
                    if (! filter_var(trim($value), FILTER_VALIDATE_EMAIL) && PhoneNormalizer::normalizePhone($value) === null) {
                        $fail(__('auth::customer.invalid_identity'));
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
