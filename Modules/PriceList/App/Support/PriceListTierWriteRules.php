<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Support;

final class PriceListTierWriteRules
{
    public const MAX_QUANTITY = 1000;

    public static function items(int $limit): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.$limit],
            'items.*' => ['required', 'array:variant_id,min_quantity,price,create_only'],
            'items.*.variant_id' => ['required', 'integer', 'min:1'],
            'items.*.min_quantity' => ['required', 'integer', 'between:1,'.self::MAX_QUANTITY],
            'items.*.price' => ['present', 'nullable', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D'],
            'items.*.create_only' => ['sometimes', 'boolean'],
        ];
    }

    public static function percentage(): array
    {
        return ['sometimes', 'nullable', 'numeric', 'between:-100,100', 'regex:/^[+-]?\d{1,3}(?:\.\d{1,4})?$/D'];
    }
}
