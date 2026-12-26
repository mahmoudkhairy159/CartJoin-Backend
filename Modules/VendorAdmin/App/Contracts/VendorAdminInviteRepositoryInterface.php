<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface VendorAdminInviteRepositoryInterface extends CrudRepositoryInterface
{
    public function getAllForVendor(int $vendorId, array $filters = []): Builder;
}
