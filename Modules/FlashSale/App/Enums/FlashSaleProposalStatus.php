<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum FlashSaleProposalStatus: int
{
    use IntegerEnumNames;

    case PENDING = 1;
    case APPROVED = 2;
    case REJECTED = 3;
    case WITHDRAWN = 4;
    case SUPERSEDED = 5;

    public function label(): string
    {
        return __('flashsale::marketplace.status.'.strtolower($this->name));
    }
}
