<?php

namespace Modules\Core\App\Http\Requests\Admin\CoreConfig;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateCoreConfigRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [];

        $requestConfigs = request()->all();
        $configs = config('core_config');

        foreach ($requestConfigs as $key => $requestConfig) {
            if (array_key_exists($key, $configs)) {
                $config = $configs[$key];
                $rules[$key] = $config['validation'];
            }
        }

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
            'statusCode' => 422
        ], 422));
    }
}
