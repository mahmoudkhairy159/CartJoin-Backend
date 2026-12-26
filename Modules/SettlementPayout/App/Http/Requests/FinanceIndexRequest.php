<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests;

use App\Support\FinanceListFilters;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

abstract class FinanceIndexRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'per_page' => ['sometimes', 'integer'],
        ];
    }

    protected function referenceRules(): array
    {
        return $this->idRules('tenantId', 'vendorId', 'currencyId');
    }

    public function after(): array
    {
        return [...parent::after(), FinanceListFilters::validate(...)];
    }
}
