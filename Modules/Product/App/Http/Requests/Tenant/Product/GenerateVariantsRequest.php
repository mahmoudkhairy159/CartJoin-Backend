<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Contracts\AttributeValueServiceInterface;

class GenerateVariantsRequest extends BaseFormRequest
{
    private const BATCH_LIMIT = 500;

    /** Each row contains the tenant's candidate values for one dimension. */
    public function rules(): array
    {
        // Reject oversized selections before expanding wildcard rules or querying individual IDs.
        $matrix = $this->input('matrix');
        if (is_array($matrix) && $this->exceedsBatchLimit($matrix)) {
            return [
                'matrix' => [static function (string $attribute, mixed $value, Closure $fail): void {
                    $fail(__('product::app.products.variant-batch-limit', ['limit' => self::BATCH_LIMIT]));
                }],
            ];
        }

        return [
            'matrix' => ['required', 'array', 'min:1'],
            'matrix.*' => ['array', 'min:1'],
            'matrix.*.*' => ['bail', 'required', 'integer', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return ['matrix.*.*.distinct' => __('product::app.products.variant-duplicate-value')];
    }

    /** @return list<Closure(Validator): void> */
    public function after(AttributeValueServiceInterface $values): array
    {
        return [static function (Validator $validator) use ($values): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $matrix = $validator->validated()['matrix'];
            $attributes = $values->attributeIdsByValueId(array_map('intval', Arr::flatten($matrix, 1)));
            $used = [];
            foreach ($matrix as $row => $ids) {
                $dimension = null;
                foreach ($ids as $column => $id) {
                    $attribute = $attributes[(int) $id] ?? null;
                    if ($attribute === null) {
                        $validator->errors()->add("matrix.$row.$column", __('product::app.products.variant-unknown-value'));

                        continue;
                    }
                    $dimension ??= $attribute;
                    if ($attribute !== $dimension) {
                        $validator->errors()->add("matrix.$row.$column", __('product::app.products.variant-mixed-attributes'));
                    }
                }
                if ($dimension !== null) {
                    if (isset($used[$dimension])) {
                        $validator->errors()->add("matrix.$row", __('product::app.products.variant-duplicate-attribute'));
                    }
                    $used[$dimension] = true;
                }
            }
        }];
    }

    private function exceedsBatchLimit(array $matrix): bool
    {
        if (count($matrix) > self::BATCH_LIMIT) {
            return true;
        }

        $cells = 0;
        $combinations = 1;
        foreach ($matrix as $values) {
            if (! is_array($values) || $values === []) {
                continue;
            }

            $cells += count($values);
            $combinations *= count($values);
            if ($cells > self::BATCH_LIMIT || $combinations > self::BATCH_LIMIT) {
                return true;
            }
        }

        return false;
    }
}
