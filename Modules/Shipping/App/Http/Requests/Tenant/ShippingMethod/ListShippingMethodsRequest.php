<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingMethod;

use Illuminate\Validation\Rule;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Http\Requests\Tenant\SortableShippingListRequest;

final class ListShippingMethodsRequest extends SortableShippingListRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('shippingZoneId'),
            'type' => ['nullable', 'integer', Rule::enum(ShippingMethodType::class)],
        ];
    }
}
