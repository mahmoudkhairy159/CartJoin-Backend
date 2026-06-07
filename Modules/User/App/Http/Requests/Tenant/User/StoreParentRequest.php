<?php

namespace Modules\User\App\Http\Requests\Tenant\User;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\User\App\Enums\UserTypeEnum;

class StoreParentRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'username' => ['nullable', 'string', 'min:6', 'max:256', 'unique:users,username'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                'unique:users,phone',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:256',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'address' => ['required', 'string', 'max:1000'],
            'address_latitude' => ['required', 'numeric', 'between:-90,90'],
            'address_longitude' => ['required', 'numeric', 'between:-180,180'],
            'status' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'tenant_contract_id' => ['required', 'integer', Rule::exists('tenant_contracts', 'id')
                ->where('tenant_id', auth('tenant-api')->user()->tenant_id)],
            'type' => ['required', 'integer', Rule::in(UserTypeEnum::getValues())],

        ];
    }

    /**
     * Prepare data for validation
     */
    protected function prepareForValidation()
    {
        // Automatically set tenant_id from authenticated tenant
        $this->merge([
            'tenant_id' => auth('tenant-api')->id(),
        ]);
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Handle a failed validation attempt.
     *
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => 'Validation Error',
            'statusCode' => 422,
        ], 422));
    }
}
