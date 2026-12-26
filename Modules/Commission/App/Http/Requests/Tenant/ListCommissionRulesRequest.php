<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant;

use App\Support\ListDateRange;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListCommissionRulesRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('vendorId', 'categoryId', 'productId', 'currencyId'),
            ...$this->amountRules(),
            ...ListDateRange::rules(),
            'priority' => ['nullable', 'integer'],
            'type' => ['nullable', 'string'],
            'scope' => ['nullable', 'in:product,category,vendor,tenant'],
            'status' => ['nullable', 'string'],
        ];
    }
}
