<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantOwner;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateTenantOwnerRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'owners' => ['required', 'array'],
            'owners.*.id' => ['nullable', 'integer', 'exists:tenant_owners,id'],
            'owners.*.tenant_id' => ['required', 'exists:tenants,id'],
            'owners.*.name' => ['required', 'string', 'max:255'],
            'owners.*.title' => ['nullable', 'string', 'max:255'],
            'owners.*.phone' => ['nullable', 'string', 'max:255'],
            'owners.*.email' => ['nullable', 'email', 'max:255'],
            'owners.*.status' => ['nullable', 'in:0,1'],
            'owners.*.image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'deleted_owners' => ['nullable', 'array'],
            'deleted_owners.*' => ['nullable', 'integer', 'exists:tenant_owners,id'],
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
