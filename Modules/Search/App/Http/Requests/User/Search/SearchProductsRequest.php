<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Requests\User\Search;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class SearchProductsRequest extends BaseFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     * Public endpoint — no auth required (guests can search).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'max:255'],
            'categoryId' => ['sometimes', 'integer'],
            'minRating' => ['sometimes', 'integer', 'between:1,5'],
            'attributeValueId' => ['sometimes', 'integer', 'min:1'],
            'vendorId' => ['sometimes', 'integer', 'min:1'],
            'brandId' => ['sometimes', 'integer'],
            'minPrice' => ['sometimes', 'numeric', 'min:0'],
            'maxPrice' => ['sometimes', 'numeric', 'min:0'],
            'inStock' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
