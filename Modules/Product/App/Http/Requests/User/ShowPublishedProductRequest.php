<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\User;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Product\App\Contracts\ProductServiceInterface;

final class ShowPublishedProductRequest extends PublishedProductRequest
{
    protected function failedValidation(Validator $validator): void
    {
        // Preserve the same 404 as a normal read without duplicating successful lookups.
        try {
            app(ProductServiceInterface::class)->publishedBySlug($this->storeId(), (string) $this->route('slug'));
        } catch (ModelNotFoundException) {
            throw new HttpResponseException($this->errorResponse([], __('basemodule::app.not-found'), 404));
        }

        parent::failedValidation($validator);
    }
}
