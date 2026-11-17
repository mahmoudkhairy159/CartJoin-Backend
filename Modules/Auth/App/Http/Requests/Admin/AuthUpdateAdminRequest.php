<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Admin;

use Illuminate\Support\Facades\Auth;
use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AuthUpdateAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    public function rules(): array
    {
        return [
            'name' => ['required', 'min:6', 'max:256'],
            'username' => ['required', 'string', 'min:6', 'max:256', 'unique:admins,username,'.Auth::id()],
            'email' => ['nullable', 'email', 'unique:admins,email,'.Auth::id()],
            'phone' => [
                'required',
                'regex:/^\+?\d{10,14}$/',
                'unique:admins,phone,'.Auth::id(),
            ],
            'birth_date' => ['nullable', 'date'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:5000'],
            // SEC-007 — no password field: credential changes go exclusively
            // through the dedicated change-password endpoint, which proves
            // the current password before writing a new one.
        ];
    }
}
