<?php

namespace Modules\User\App\Http\Requests\Tenant\User;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\User\App\Enums\UserTypeEnum;

class UpdateUserRequest extends FormRequest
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
            'address' => ['required', 'string', 'max:1000'],
            'address_latitude' => ['required', 'numeric', 'between:-90,90'],
            'address_longitude' => ['required', 'numeric', 'between:-180,180'],
            'status' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'type' => ['required', 'integer', Rule::in(UserTypeEnum::getValues())],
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
