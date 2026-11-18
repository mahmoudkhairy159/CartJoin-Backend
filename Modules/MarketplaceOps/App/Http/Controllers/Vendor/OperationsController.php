<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Controllers\Vendor;

use Modules\MarketplaceOps\App\Enums\OperationsActorType;

final class OperationsController extends \Modules\MarketplaceOps\App\Http\Controllers\OperationsController
{
    protected const GUARD = 'vendor-api';

    protected const PERMISSION = 'vendorPermission';

    protected const ACTOR = OperationsActorType::VENDOR;
}
