<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Admin;

use App\Support\ListDateRange;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListOrdersRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('currencyId', 'productId', 'couponId', 'vendorId', 'userId', 'tenantId'),
            ...$this->amountRules(),
            ...ListDateRange::rules(),
            'status' => ['nullable', 'string'],
            'paymentStatus' => ['nullable', 'string'],
            'shippingStatus' => ['nullable', 'string'],
            'sortBy' => ['nullable', 'string'],
            'sortDirection' => ['sometimes', 'in:asc,desc,ASC,DESC'],
        ];
    }
}
