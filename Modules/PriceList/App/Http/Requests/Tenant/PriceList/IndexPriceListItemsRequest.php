<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\PriceList\App\Http\Requests\Shared\PriceListPageRequest;

final class IndexPriceListItemsRequest extends PriceListPageRequest
{
    protected const FLAG = 'include_revision';

    public function rules(): array
    {
        return parent::rules() + [self::FLAG => ['sometimes', 'boolean']];
    }

    public function includeRevision(): bool
    {
        return (bool) $this->validated(self::FLAG, false);
    }
}
