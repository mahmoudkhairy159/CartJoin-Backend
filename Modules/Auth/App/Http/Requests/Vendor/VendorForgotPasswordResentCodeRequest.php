<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Vendor;

use Modules\Auth\App\Traits\AcceptsPhoneRecoveryIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VendorForgotPasswordResentCodeRequest extends BaseFormRequest
{
    use AcceptsPhoneRecoveryIdentity;

    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
        ];
    }
}
