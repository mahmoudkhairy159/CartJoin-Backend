<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Platform;

use App\Support\PhoneNormalizer;
use Modules\Auth\App\Http\Requests\User\ForgotPasswordRequest;

final class GlobalCustomerRecoveryRequest extends ForgotPasswordRequest
{
    public function rules(): array
    {
        return [
            'identity' => ['required', 'string', 'max:254', function ($attribute, $value, $fail): void {
                if (! filter_var(trim($value), FILTER_VALIDATE_EMAIL) && PhoneNormalizer::normalizePhone($value) === null) {
                    $fail(__('auth::customer.invalid_identity'));
                }
            }],
            'tenant_id' => ['prohibited'],
        ];
    }
}
