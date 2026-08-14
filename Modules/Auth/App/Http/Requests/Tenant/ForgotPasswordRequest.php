<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ForgotPasswordRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // SEC-005 — no `exists:` rule: identity existence must never be
            // disclosed via validation status before the enumeration-safe
            // service runs.
            'email' => ['required', 'email', 'max:255'],
        ];
    }
}
