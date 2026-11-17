<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Admin;

use Modules\Admin\App\Support\AdminPasswordRules;
use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        // REQ-025-006: resolve the route's {id} via $this->route('id') to match
        // the sibling UpdateRoleRequest, instead of the magic request()->id
        // property access. Behavior (which record is excluded from the
        // uniqueness check) is unchanged.
        $adminId = $this->route('id');

        return [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'email' => [
                'required',
                'email',
                'unique:admins,email,'.$adminId,
            ],
            'phone' => [
                'required',
                'regex:/^\+?\d{10,14}$/',
                'unique:admins,phone,'.$adminId,
            ],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'is_active' => ['required', 'in:1,0'],
            'blocked' => ['required', 'in:1,0'],
            'role_id' => ['required', 'exists:roles,id'],
            'password' => AdminPasswordRules::rules(required: false, confirmed: true),
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:5000'],

        ];
    }
}
