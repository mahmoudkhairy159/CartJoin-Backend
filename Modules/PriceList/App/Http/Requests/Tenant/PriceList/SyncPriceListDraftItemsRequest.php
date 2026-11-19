<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\PriceList\App\Support\PriceListTierWriteRules;

final class SyncPriceListDraftItemsRequest extends VersionRevisionRequest
{
    public function rules(): array
    {
        return [...parent::rules(), ...PriceListTierWriteRules::items(200)];
    }
}
