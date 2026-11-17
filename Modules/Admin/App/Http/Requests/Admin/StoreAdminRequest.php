<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Admin;

use Modules\Admin\App\Support\AdminPasswordRules;
use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'username' => ['nullable', 'string', 'min:6', 'max:256', 'unique:admins,username'],
            'email' => ['nullable', 'email', 'unique:admins,email'],
            'phone' => [
                'required',
                'regex:/^\+?\d{10,14}$/',
                'unique:admins,phone',
            ],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'is_active' => ['required', 'in:1,0'],
            'blocked' => ['required', 'in:1,0'],
            'role_id' => ['required', 'exists:roles,id'],
            'password' => AdminPasswordRules::rules(required: true, confirmed: true),
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:5000'],
        ];
    }
}
