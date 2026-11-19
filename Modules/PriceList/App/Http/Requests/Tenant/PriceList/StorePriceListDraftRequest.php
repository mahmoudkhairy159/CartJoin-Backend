<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\PriceList\App\Support\PriceListTierWriteRules;

final class StorePriceListDraftRequest extends StorePriceListRequest
{
    public function rules(): array
    {
        return [...parent::rules(), ...SaveContractCatalogRequest::assignments(), 'percentage_adjustment' => PriceListTierWriteRules::percentage()];
    }
}
