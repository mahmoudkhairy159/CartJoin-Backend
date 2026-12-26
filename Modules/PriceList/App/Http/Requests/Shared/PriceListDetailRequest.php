<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Shared;

abstract class PriceListDetailRequest extends PriceListReadRequest
{
    protected const FLAG = 'include_items';

    public function rules(): array
    {
        return [self::FLAG => ['sometimes', 'boolean']];
    }

    public function includeItems(): bool
    {
        return (bool) $this->validated(self::FLAG, true);
    }
}
