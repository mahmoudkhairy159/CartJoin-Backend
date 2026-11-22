<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum TenantBranchStatus: int
{
    use IntegerEnumNames;

    case DRAFT = 1;
    case ACTIVE = 2;
    case CLOSING = 3;
    case ARCHIVED = 4;

    public function label(): string
    {
        return __('tenant::branch.status.'.strtolower($this->name));
    }
}
