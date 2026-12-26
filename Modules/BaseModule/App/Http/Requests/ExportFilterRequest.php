<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests;

use App\Support\FilterKeys;
use App\Support\ListDateRange;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/** Accept export filters in the query or POST body. Never persist the entire request in a job. */
abstract class ExportFilterRequest extends BaseFormRequest
{
    protected const IDS = [];
    protected const FLAGS = [];
    protected const DATE_RANGE = null;

    public function validationData(): array
    {
        $data = FilterKeys::normalize($this->input());
        foreach (static::FLAGS as $key) {
            if (is_string($data[$key] ?? null) && ! in_array($data[$key], ['', '0', '1'], true)) {
                $flag = filter_var($data[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($flag !== null) {
                    $data[$key] = (int) $flag;
                }
            }
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:500'],
            ...array_fill_keys(static::IDS, ['nullable', 'integer', 'min:1']),
            ...array_fill_keys(static::FLAGS, ['nullable', 'boolean']),
            ...(static::DATE_RANGE === null ? [] : ListDateRange::rules(static::DATE_RANGE)),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (static::DATE_RANGE !== null) {
                ListDateRange::validate($validator, static::DATE_RANGE);
            }

            $input = $this->input();
            foreach (array_keys($validator->getRules()) as $key) {
                $alias = Str::snake($key);
                if ($alias !== $key && array_key_exists($key, $input) && array_key_exists($alias, $input)
                    && $input[$alias] !== $input[$key]) {
                    $validator->errors()->add($key, __('validation.same', ['attribute' => $key, 'other' => $alias]));
                }
            }
        }];
    }
}
