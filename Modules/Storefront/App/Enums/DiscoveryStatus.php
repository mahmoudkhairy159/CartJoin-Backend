<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum DiscoveryStatus: int
{
    use IntegerEnumNames;

    case PENDING = 1;
    case APPROVED = 2;
    case REJECTED = 3;

    public function label(): string
    {
        return ucfirst(strtolower($this->name));
    }
}
