<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use Illuminate\Contracts\Validation\Validator;

final class ProductReviewRequest extends \Modules\Product\App\Http\Requests\Shared\ProductReviewRequest
{
    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
