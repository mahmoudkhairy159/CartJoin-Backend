<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\Resources\Json\ResourceCollection;

final class ApiPagination
{
    public const DEFAULT_SIZE = 15;

    public const MAX_SIZE = 100;

    public static function limit(mixed $size, int $default = self::DEFAULT_SIZE): int
    {
        $size = filter_var($size, FILTER_VALIDATE_INT);

        return max(1, min(self::MAX_SIZE, $size === false ? $default : $size));
    }

    public static function metadata(Paginator|CursorPaginator $page): array
    {
        if ($page instanceof CursorPaginator) {
            return self::canonical([
                'mode' => 'cursor',
                'per_page' => $page->perPage(),
                'prev_cursor' => $page->previousCursor()?->encode(),
                'next_cursor' => $page->nextCursor()?->encode(),
            ]);
        }

        return self::canonical([
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'total' => $page instanceof LengthAwarePaginator ? $page->total() : null,
            'last_page' => $page instanceof LengthAwarePaginator ? $page->lastPage() : null,
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ]);
    }

    public static function normalize(mixed $data): mixed
    {
        if ($data instanceof ResourceCollection && self::isPaginator($data->resource)) {
            $page = self::metadata($data->resource);
            $resolved = $data->resolve();

            if (array_is_list($resolved)) {
                return ['data' => $resolved, 'pagination' => $page];
            }

            $legacy = $resolved['pagination'] ?? null;

            return [...$resolved, 'pagination' => is_array($legacy) ? array_replace($legacy, $page) : $page];
        }

        if (self::isPaginator($data)) {
            return ['data' => $data->items(), 'pagination' => self::metadata($data)];
        }

        if (is_array($data) && isset($data['pagination']) && is_array($data['pagination'])) {
            $data['pagination'] = self::canonical($data['pagination']);
        }

        return $data;
    }

    private static function isPaginator(mixed $data): bool
    {
        return $data instanceof Paginator || $data instanceof CursorPaginator;
    }

    private static function canonical(array $data): array
    {
        return array_replace([
            'mode' => 'offset',
            'per_page' => self::DEFAULT_SIZE,
            'current_page' => null,
            'last_page' => null,
            'total' => null,
            'from' => null,
            'to' => null,
            'next_cursor' => null,
            'prev_cursor' => null,
        ], $data);
    }
}
