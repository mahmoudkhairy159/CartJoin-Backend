<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Admin;

use App\Support\ListDateRange;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListOrdersRequest extends ListQueryRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['sortBy'] ?? null)) {
            $data['sortBy'] = Str::snake($data['sortBy']);
        }

        return $data;
    }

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
            'sortBy' => ['nullable', 'string', 'in:id,order_number,grand_total,placed_at,created_at,updated_at,status,payment_status,shipping_status'],
            'sortDirection' => ['sometimes', 'in:asc,desc,ASC,DESC'],
        ];
    }
}
