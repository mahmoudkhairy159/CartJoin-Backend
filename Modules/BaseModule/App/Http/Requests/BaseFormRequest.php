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
            // `success` is part of the documented error envelope
            // ({success, statusCode, message, errors}); 422s were the one
            // shape that omitted it, so a client branching on it saw
            // undefined for validation errors alone.
            'success' => false,
            'errors' => $validator->errors(),
            'message' => __('basemodule::app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }
}
