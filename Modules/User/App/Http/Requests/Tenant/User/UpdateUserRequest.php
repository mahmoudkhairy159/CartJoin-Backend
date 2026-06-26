<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Tenant\User;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $userId = $this->route('id') ?? $this->route('user');

        return [
            'name' => ['nullable', 'string', 'min:3', 'max:255'],
            //   'username' => ['required', 'string', 'min:3', 'max:255', 'unique:users,username,' . $userId],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', 'unique:users,email,'.$userId],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                'unique:users,phone,'.$userId,
            ],
            'password' => [
                'nullable',
                'string',
                'min:8',
                'max:256',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
        ];
    }

    /**
     * Prepare data for validation
     */
    protected function prepareForValidation()
    {
        $tenantAdmin = auth('tenant-api')->user();

        $this->merge([
            'tenant_id' => $tenantAdmin?->tenant_id,
        ]);
    }
}
