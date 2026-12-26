<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use EloquentFilter\ModelFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Validator;

final class ListDateRange
{
    public static function rules(string $key = 'dateRange'): array
    {
        $date = ['bail', 'required_with:'.$key, 'string', 'date_format:Y-m-d,Y-m-d H:i:s,Y-m-d H:i:s.u,Y-m-d H:i:s.v'];

        return [
            $key => ['sometimes', 'array', 'list', 'size:2'],
            $key.'.0' => $date,
            $key.'.1' => $date,
        ];
    }

    public static function validate(Validator $validator, string $key = 'dateRange'): void
    {
        $range = $validator->getData()[$key] ?? null;
        if ($validator->errors()->isNotEmpty() || $range === null) {
            return;
        }

        [$from, $to] = $range;
        $end = CarbonImmutable::parse($to, 'UTC');
        if (strlen($to) === 10) {
            $end = $end->endOfDay();
        }
        if (CarbonImmutable::parse($from, 'UTC')->greaterThan($end)) {
            $validator->errors()->add($key.'.1', __('validation.after_or_equal', [
                'attribute' => $key.'.1', 'date' => $key.'.0',
            ]));
        }
    }

    /** Include the whole final calendar day without truncating fractional seconds. */
    public static function apply(Builder|ModelFilter $query, array $range, string $column = 'created_at'): void
    {
        if (count($range) !== 2) {
            return;
        }

        [$from, $to] = array_values($range);
        if (is_string($to) && strlen($to) === 10) {
            $until = CarbonImmutable::parse($to, 'UTC')->addDay()->toDateString();
            $query->where($column, '>=', $from)->where($column, '<', $until);

            return;
        }

        $query->whereBetween($column, [$from, $to]);
    }
}
