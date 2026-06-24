<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class BaseFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors'     => $validator->errors(),
            'message'    => __('basemodule::app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }
}
