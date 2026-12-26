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

    public static function through(Builder|ModelFilter $query, string $to, string $column = 'created_at'): void
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $to, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $query->where($column, '<', CarbonImmutable::parse($to, 'UTC')->addDay()->toDateString());

            return;
        }

        $query->where($column, '<=', $to);
    }

    /** Include the whole final calendar day without truncating fractional seconds. */
    public static function apply(Builder|ModelFilter $query, array $range, string $column = 'created_at'): void
    {
        if (count($range) !== 2) {
            return;
        }

        [$from, $to] = array_values($range);
        if (is_string($to) && strlen($to) === 10) {
            $query->where($column, '>=', $from);
            self::through($query, $to, $column);

            return;
        }

        $query->whereBetween($column, [$from, $to]);
    }
}
