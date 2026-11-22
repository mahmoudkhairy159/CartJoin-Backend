<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Admin\User;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\User\App\Rules\GlobalCustomerIdentity;

class StoreUserRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email) && trim($email) === '') {
            $this->merge(['email' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'username' => ['nullable', 'string', 'min:6', 'max:256', Rule::unique('users', 'username'), new GlobalCustomerIdentity],
            'email' => ['nullable', 'email', Rule::unique('users', 'email'), new GlobalCustomerIdentity],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('users', 'phone'), new GlobalCustomerIdentity,
            ],
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
        ];
    }
}
