<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\User;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;

final class StorefrontProductRequest extends StorefrontCurrencyRequest
{
    protected function failedValidation(Validator $validator): void
    {
        // Only the invalid path needs a separate check. Valid reads use the same published query.
        $service = app(StorefrontCompositionServiceInterface::class);
        if (! $service->hasPublishedProduct((string) $this->route('slug'), $this->storeId())) {
            throw new HttpResponseException($this->errorResponse([], __('storefront::app.product.not-found'), 404));
        }

        parent::failedValidation($validator);
    }
}
