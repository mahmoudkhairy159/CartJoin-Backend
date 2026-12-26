<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant;

use App\Support\ListDateRange;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListOrdersRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('currencyId', 'productId', 'couponId', 'vendorId', 'userId'),
            ...$this->amountRules(),
            ...ListDateRange::rules(),
            'status' => ['nullable', 'string'],
            'paymentStatus' => ['nullable', 'string'],
            'shippingStatus' => ['nullable', 'string'],
        ];
    }
}
