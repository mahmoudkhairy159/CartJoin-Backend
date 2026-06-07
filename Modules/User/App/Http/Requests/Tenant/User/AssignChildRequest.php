<?php

namespace Modules\User\App\Http\Requests\Tenant\User;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssignChildRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
            'child_id' => [
                'required',
                'integer',
                'exists:users,id',
                'different:parent_id',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'parent_id.required' => __('user::app.parent_child.parent_id_required'),
            'parent_id.exists' => __('user::app.parent_child.parent_not_found'),
            'child_id.required' => __('user::app.parent_child.child_id_required'),
            'child_id.exists' => __('user::app.parent_child.child_not_found'),
            'child_id.different' => __('user::app.parent_child.parent_child_same'),
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => 'Validation Error',
            'statusCode' => 422,
        ], 422));
    }
}
