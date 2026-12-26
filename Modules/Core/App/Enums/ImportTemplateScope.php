<?php

declare(strict_types=1);

namespace Modules\Core\App\Enums;

enum ImportTemplateScope: string
{
    case Admin = 'admin-api';
    case Tenant = 'tenant-api';
}
