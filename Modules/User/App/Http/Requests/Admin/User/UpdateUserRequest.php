<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Admin\User;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\User\App\Rules\GlobalCustomerIdentity;

class UpdateUserRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('email') && trim((string) $this->input('email')) === '') {
            $this->merge(['email' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $userId = $this->route('id') ?? $this->route('user');
        $existing = DB::table('users')->where('id', $userId)->first(['tenant_id']);
        $tenantId = $existing?->tenant_id ?? $this->integer('tenant_id');

        return [
            'name' => ['nullable', 'string', 'min:3', 'max:255'],
            //  'username' => ['required', 'string', 'min:3', 'max:255', 'unique:users,username,' . $userId],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId), new GlobalCustomerIdentity((int) $userId)],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('users', 'phone')->ignore($userId), new GlobalCustomerIdentity((int) $userId),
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
            'tenant_id' => ['sometimes', 'nullable', 'integer', 'exists:tenants,id',
                function (string $attribute, mixed $value, \Closure $fail) use ($existing): void {
                    if ($existing !== null && (int) $value !== (int) $existing->tenant_id) {
                        $fail(__('user::app.users.signup-origin-immutable'));
                    }
                },
            ],
        ];
    }
}
