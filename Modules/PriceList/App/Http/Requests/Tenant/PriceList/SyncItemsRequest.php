<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\PriceList\App\Support\PriceListItemWriteRules;

class SyncItemsRequest extends PriceListRevisionRequest
{
    public function rules(): array
    {
        return parent::rules() + PriceListItemWriteRules::rules();
    }
}
