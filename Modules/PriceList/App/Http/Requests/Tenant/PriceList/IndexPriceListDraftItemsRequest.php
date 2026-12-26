<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\PriceList\App\Http\Requests\Shared\PriceListPageRequest;

final class IndexPriceListDraftItemsRequest extends PriceListPageRequest
{
    protected const REQUIRES_DRAFT = true;

    protected const DEFAULT_SIZE = 25;
}
