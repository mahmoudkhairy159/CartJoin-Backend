<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserRequest extends BaseFormRequest
{
    /**
     * SEC-002 — `phone` is intentionally not accepted here. It is a
     * verified login identity; changing it must go through a protected,
     * OTP-confirmed transition (currently disabled — see
     * `Modules\Auth\App\Http\Controllers\User\PhoneChangeController`), not
     * generic profile CRUD. Accepting it here silently invalidated
     * `phone_verified_at` without re-proving ownership of the new number.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
        ];
    }
}
