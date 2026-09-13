<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Accept a filter under either spelling.
 *
 * Every client on these guards sends filters in camelCase — `isActive`,
 * `createdBy`, `countryId` — and most services read them that way. A handful
 * read the snake_case column name instead (`tier_id`, `entry_type`,
 * `date_from`, `case_type`), so the same request had to spell those four
 * differently from the rest, and a caller following the convention got an
 * unfiltered list back with no error to explain it.
 *
 * Normalising here means a service can keep reading whichever spelling it
 * already reads, while the client sends one consistent casing. The original
 * key is always preserved; only the missing twin is added.
 */
final class FilterKeys
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function normalize(array $filters): array
    {
        foreach ($filters as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            $snake = Str::snake($key);
            $camel = Str::camel($key);

            // A key already present wins: an explicit `tier_id=1&tierId=2` is
            // the caller's problem, and silently overwriting one with the
            // other would pick a winner at random.
            if ($snake !== $key && ! array_key_exists($snake, $filters)) {
                $filters[$snake] = $value;
            }

            if ($camel !== $key && ! array_key_exists($camel, $filters)) {
                $filters[$camel] = $value;
            }
        }

        return $filters;
    }
}
