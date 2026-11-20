<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AdminDropdown
{
    public static function resolve(Builder $query, ?int $perPage = null): LengthAwarePaginator
    {
        return $query->paginate(ApiPagination::limit($perPage, 20));
    }

    public static function perPageFromRequest(int $default = 20): int
    {
        return ApiPagination::limit(request()->query('per_page'), $default);
    }

    /**
     * Same per_page resolution as typical paginated index() actions in this app.
     */
    public static function perPageFromIndex(): int
    {
        return self::perPageFromRequest(self::perPageFromConfig());
    }

    public static function perPageFromRequestDefault(int $default): int
    {
        return self::perPageFromRequest($default);
    }

    public static function perPageFromConfig(): int
    {
        return ApiPagination::limit(config('app.pagination.per_page'));
    }

    public static function taxPerPageFromRequest(?int $default = null): ?int
    {
        if (! request()->has('per_page')) {
            return $default;
        }

        return self::perPageFromRequest($default ?? 20);
    }
}
