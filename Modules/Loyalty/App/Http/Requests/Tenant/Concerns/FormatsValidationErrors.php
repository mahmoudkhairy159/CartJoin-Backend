<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

trait FormatsValidationErrors
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('validation.failed'),
            'statusCode' => 422,
        ], 422));
    }
}
