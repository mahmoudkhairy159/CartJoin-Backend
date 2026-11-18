<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Controllers\Tenant;

use Modules\MarketplaceOps\App\Enums\OperationsActorType;

final class OperationsController extends \Modules\MarketplaceOps\App\Http\Controllers\OperationsController
{
    protected const GUARD = 'tenant-api';

    protected const PERMISSION = 'tenantPermission';

    protected const ACTOR = OperationsActorType::TENANT;
}
