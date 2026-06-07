<?php

namespace Modules\Admin\App\Http\Requests\Role;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Admin\App\Models\Role;

class UpdateRoleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {

        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('role_translations', 'name')
                    ->where('locale', $locale)
                    ->ignore($this->route('id'), 'role_id'),
            ];
            $rules[$locale.'.description'] = [
                'nullable',
                'string',
                'max:5000',
                'min:6',
            ];
        }

        $rules['permission_type'] = ['required', 'in:'.Role::PERMISSION_TYPE_ALL.','.Role::PERMISSION_TYPE_CUSTOM];
        $rules['permissions'] = ['array', 'required_if:permission_type,'.Role::PERMISSION_TYPE_CUSTOM];
        $rules['can_control_any_contract'] = ['sometimes', 'in:0,1'];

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
