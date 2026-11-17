<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Admin\User;

use App\Support\PhoneNormalizer;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\User\App\Rules\GlobalCustomerIdentity;

class StoreUserRequest extends BaseFormRequest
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
        $tenantId = $this->integer('tenant_id');

        return [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'username' => ['nullable', 'string', 'min:6', 'max:256', Rule::unique('users', 'username'), new GlobalCustomerIdentity],
            'email' => ['nullable', 'email', Rule::unique('users', 'email'), new GlobalCustomerIdentity],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('users', 'phone'), new GlobalCustomerIdentity,
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:256',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
        ];
    }

    protected function passedValidation(): void
    {
        $normalizedPhone = PhoneNormalizer::normalizePhone((string) $this->input('phone'));

        $this->merge([
            'phone' => $normalizedPhone ?? $this->input('phone'),
            'normalized_phone' => $normalizedPhone,
            'phone_verified_at' => now(),
            'must_change_password' => 1,
        ]);
    }
}
