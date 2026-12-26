<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

trait RespondsWithEditorialValidationErrors
{
    use ApiResponseTrait;

    /** Match the localized validation summary returned by HandlesEditorialWrites. */
    protected function failedValidation(Validator $validator): void
    {
        $exception = new ValidationException($validator);

        throw new HttpResponseException($this->errorResponse($exception->errors(), $exception->getMessage(), 422));
    }
}
