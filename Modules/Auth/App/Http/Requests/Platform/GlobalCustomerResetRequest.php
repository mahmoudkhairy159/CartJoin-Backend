<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Platform;

use App\Support\PhoneNormalizer;
use Modules\Auth\App\Http\Requests\User\ResetPasswordRequest;

final class GlobalCustomerResetRequest extends ResetPasswordRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['identity'] = ['required', 'string', 'max:254', function ($attribute, $value, $fail): void {
            if (! filter_var(trim($value), FILTER_VALIDATE_EMAIL) && PhoneNormalizer::normalizePhone($value) === null) {
                $fail(__('auth::customer.invalid_identity'));
            }
        }];
        $rules['password'][] = 'string';
        $rules['password'][] = 'max:128';
        $rules['tenant_id'] = ['prohibited'];

        return $rules;
    }
}
