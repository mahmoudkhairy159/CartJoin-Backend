<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Models\PriceListItem;

class PriceListItemRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PriceListItem::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
