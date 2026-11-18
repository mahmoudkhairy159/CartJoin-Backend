<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Controllers\Admin;

use Modules\MarketplaceOps\App\Enums\OperationsActorType;

final class OperationsController extends \Modules\MarketplaceOps\App\Http\Controllers\OperationsController
{
    protected const GUARD = 'admin-api';

    protected const PERMISSION = 'permission';

    protected const ACTOR = OperationsActorType::PLATFORM;
}
