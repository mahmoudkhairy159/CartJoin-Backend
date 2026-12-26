<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests;

use App\Support\FilterKeys;
use App\Support\ListDateRange;

/**
 * List endpoints authenticate through route middleware. Each request declares
 * only filters supported by its guard. Never forward the raw input to a model.
 */
abstract class ListQueryRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return FilterKeys::normalize($this->query());
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->except(['page', 'per_page', 'sortBy', 'sortDirection']);
    }

    protected function idRules(string ...$keys): array
    {
        return array_fill_keys($keys, ['nullable', 'integer', 'min:1']);
    }

    protected function amountRules(): array
    {
        return [
            'amountRange' => ['sometimes', 'array', 'list', 'size:2'],
            'amountRange.*' => ['required', 'numeric'],
        ];
    }

    public function after(): array
    {
        return [static function (\Illuminate\Validation\Validator $validator): void {
            if (isset($validator->getRules()['dateRange'])) {
                ListDateRange::validate($validator);
            }
        }];
    }
}
