<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Support;

final class PriceListItemWriteRules
{
    public static function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'items.*.variant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.price' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'items.*.min_quantity' => ['sometimes', 'integer', 'between:1,4294967295'],
            'items.*.create_only' => ['sometimes', 'boolean'],
        ];
    }
}
