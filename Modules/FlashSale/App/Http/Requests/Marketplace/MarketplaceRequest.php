<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Marketplace;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class MarketplaceRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => $validator->errors()->first(),
            'statusCode' => 422,
        ], 422));
    }
}
