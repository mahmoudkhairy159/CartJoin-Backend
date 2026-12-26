<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

final class FinanceListFilters
{
    public static function validate(Validator $validator): void
    {
        $data = $validator->getData();
        $rules = $validator->getRules();
        foreach (array_keys($rules) as $key) {
            $alias = $key === 'per_page' ? 'perPage' : Str::snake($key);
            if ($alias !== $key && array_key_exists($alias, $data) && $data[$alias] !== ($data[$key] ?? null)) {
                $validator->errors()->add($key, __('validation.same', ['attribute' => $key, 'other' => $alias]));
            }
        }
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if (isset($rules['amountRange'], $data['amountRange']) && $data['amountRange'][0] > $data['amountRange'][1]) {
            $validator->errors()->add('amountRange.1', __('validation.gte.numeric', [
                'attribute' => 'amountRange.1', 'value' => $data['amountRange'][0],
            ]));
        }
        if (isset($rules['periodTo'], $data['periodFrom'], $data['periodTo']) && $data['periodFrom'] > $data['periodTo']) {
            $validator->errors()->add('periodTo', __('validation.after_or_equal', [
                'attribute' => 'periodTo', 'date' => 'periodFrom',
            ]));
        }
    }
}
