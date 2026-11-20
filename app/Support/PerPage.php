<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Shared list-pagination cap.
 *
 * List endpoints read `per_page` straight off the query string and pass it
 * into the paginator. An unbounded value let a single request ask the
 * database for half a million rows (invoices audit L4), so every list
 * surface clamps through this helper: 1..100, default 15.
 */
final class PerPage
{
    public const MAX = 100;

    public const DEFAULT = 15;

    public static function cap(mixed $value, int $default = self::DEFAULT, int $max = self::MAX): int
    {
        $perPage = (int) ($value ?? $default);

        if ($perPage < 1) {
            return $default;
        }

        return min($perPage, $max);
    }
}
