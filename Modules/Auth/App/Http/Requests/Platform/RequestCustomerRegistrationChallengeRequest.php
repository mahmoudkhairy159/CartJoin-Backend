<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Platform;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RequestCustomerRegistrationChallengeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'phone' => ['bail', 'required', 'string', 'max:32', function ($attribute, $value, $fail): void {
                if (PhoneNormalizer::normalizePhone($value) === null) {
                    $fail(__('auth::customer.invalid_phone'));
                }
            }],
            'tenant_id' => ['prohibited'],
        ];
    }
}
