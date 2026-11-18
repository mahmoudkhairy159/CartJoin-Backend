<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class AdminDropdown
{
    public static function resolve(Builder $query, ?int $perPage = null)
    {
        if ($perPage === null) {
            return $query->get();
        }

        return $query->paginate($perPage);
    }

    public static function perPageFromRequest(int $default = 20): int
    {
        return (int) request()->integer('per_page', $default);
    }

    /**
     * Same per_page resolution as typical paginated index() actions in this app.
     */
    public static function perPageFromIndex(): int
    {
        return (int) request()->get('per_page', config('app.pagination.per_page'));
    }

    public static function perPageFromRequestDefault(int $default): int
    {
        return (int) request()->get('per_page', $default);
    }

    public static function perPageFromConfig(): int
    {
        return (int) config('app.pagination.per_page');
    }

    public static function taxPerPageFromRequest(?int $default = null): ?int
    {
        if (! request()->has('per_page')) {
            return $default;
        }

        return (int) request()->integer('per_page', $default ?? 20);
    }
}
