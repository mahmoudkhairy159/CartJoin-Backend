<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\TenantAdmin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Core\App\Enums\WeekDay;

class UpdateTenantAdminRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            'tenant_id' => ['required', 'exists:tenants,id'],
            'role_id' => ['required', 'exists:tenant_roles,id'],
            'name' => ['required', 'string', 'min:3', 'max:256'],
           // 'username' => ['required', 'string', 'min:3', 'max:256', Rule::unique('tenant_admins', 'username')->ignore($this->route('id'))],
            'email' => ['required', 'email', 'max:255', Rule::unique('tenant_admins', 'email')->ignore($this->route('id'))],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('tenant_admins', 'phone')->ignore($this->route('id'))
            ],
            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'status' => ['nullable', 'in:0,1'],
            'blocked' => ['nullable', 'in:0,1'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            // 'working_days' => ['nullable', 'array'],
            // 'working_days.*.day' => ['required_with:working_days', 'integer', 'in:' . implode(',', array_column(WeekDay::cases(), 'value'))],
            // 'working_days.*.is_open' => ['required_with:working_days', 'in:0,1'],
            // 'working_days.*.slots' => ['array', 'required_if:working_days.*.is_open,true'],
            // 'working_days.*.slots.*.from' => ['required_with:working_days.*.slots', 'date_format:H:i'],
            // 'working_days.*.slots.*.to' => ['required_with:working_days.*.slots', 'date_format:H:i', 'after:working_days.*.slots.*.from'],
        ];

        return $rules;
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
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => 'Validation Error',
            'statusCode'=>422
        ], 422));
    }
}
