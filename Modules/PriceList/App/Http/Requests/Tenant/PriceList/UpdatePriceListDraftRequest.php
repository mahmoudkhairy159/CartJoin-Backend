<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\PriceList\App\Support\PriceListTierWriteRules;

final class UpdatePriceListDraftRequest extends UpdatePriceListRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...SaveContractCatalogRequest::assignments(),
            'expected_revision' => ['required', 'integer', 'min:1'],
            'percentage_adjustment' => PriceListTierWriteRules::percentage(),
        ];
    }

    public function expectedRevision(): int
    {
        return (int) $this->validated('expected_revision');
    }
}
