<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Requests\User\Search;

use Closure;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Filters\ProductFilter;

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
            'preview' => ['sometimes', 'boolean'],
            // Multi-value id filters: 5 | "1,2" | [1, 2] (`brandId[]=1&brandId[]=2`).
            'categoryId' => ['sometimes', $this->idList()],
            'minRating' => ['sometimes', 'integer', 'between:1,5'],
            'attributeValueId' => ['sometimes', $this->idList()],
            'vendorId' => ['sometimes', $this->idList()],
            'brandId' => ['sometimes', $this->idList()],
            'minPrice' => ['sometimes', 'numeric', 'min:0'],
            'maxPrice' => ['sometimes', 'numeric', 'min:0'],
            'inStock' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Accept a single integer id, a comma list of integer ids, or an array of
     * integer ids (at most ProductFilter::MAX_FILTER_IDS entries).
     */
    private function idList(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $items = match (true) {
                is_array($value) => $value,
                is_int($value) => [$value],
                is_string($value) => explode(',', $value),
                default => null,
            };
            $valid = $items !== null && $items !== [] && count($items) <= ProductFilter::MAX_FILTER_IDS;
            foreach ($items ?? [] as $item) {
                if (! is_int($item) && ! (is_string($item) && preg_match('/^\s*\d+\s*$/', $item) === 1)) {
                    $valid = false;
                    break;
                }
            }
            if (! $valid) {
                $fail(__('validation.integer', ['attribute' => $attribute]));
            }
        };
    }
}
