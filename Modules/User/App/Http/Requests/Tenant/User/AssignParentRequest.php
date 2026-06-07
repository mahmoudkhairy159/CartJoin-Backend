<?php

namespace Modules\User\App\Http\Requests\Tenant\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssignParentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'child_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
            'parent_id' => [
                'required',
                'integer',
                'exists:users,id',
                'different:child_id', // Parent and child cannot be the same user
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'child_id.required' => __('user::app.parent_child.child_id_required'),
            'child_id.exists' => __('user::app.parent_child.child_not_found'),
            'parent_id.required' => __('user::app.parent_child.parent_id_required'),
            'parent_id.exists' => __('user::app.parent_child.parent_not_found'),
            'parent_id.different' => __('user::app.parent_child.parent_child_same'),
        ];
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
            'statusCode' => 422
        ], 422));
    }
}

