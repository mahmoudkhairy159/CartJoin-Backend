<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingRate;

use Modules\Shipping\App\Http\Requests\Tenant\SortableShippingListRequest;

final class ListShippingRatesRequest extends SortableShippingListRequest
{
    protected const FLAG = 'isFree';

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('shippingMethodId'),
            ...$this->amountRules(),
        ];
    }
}
