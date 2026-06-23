<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantAdmin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreTenantAdminProfileRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'admin_id' => ['required', 'exists:tenant_admins,id'],
            'preferred_locale' => ['nullable', 'string', 'max:10'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'preferences' => ['nullable', 'array'],
            'additional_information' => ['nullable', 'array'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'in:male,female,other'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'admin_id.required' => 'Admin ID is required',
            'admin_id.exists' => 'The specified admin does not exist',
            'preferred_locale.string' => 'Preferred locale must be a string',
            'preferred_locale.max' => 'Preferred locale cannot exceed 10 characters',
            'bio.string' => 'Bio must be a string',
            'bio.max' => 'Bio cannot exceed 1000 characters',
            'preferences.array' => 'Preferences must be an array',
            'additional_information.array' => 'Additional information must be an array',
            'date_of_birth.date' => 'Date of birth must be a valid date',
            'date_of_birth.before' => 'Date of birth must be before today',
            'gender.in' => 'Gender must be male, female, or other',
            'nationality.string' => 'Nationality must be a string',
            'nationality.max' => 'Nationality cannot exceed 100 characters',
            'national_id.string' => 'National ID must be a string',
            'national_id.max' => 'National ID cannot exceed 50 characters',
            'address.string' => 'Address must be a string',
            'address.max' => 'Address cannot exceed 500 characters',
        ];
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
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => 'Validation Error',
            'statusCode' => 422,
        ], 422));
    }
}
