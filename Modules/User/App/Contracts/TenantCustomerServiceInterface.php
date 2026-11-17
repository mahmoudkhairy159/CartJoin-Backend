<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;

interface TenantCustomerServiceInterface
{
    /** Called only after authentication; tenant comes from resolved context. */
    public function ensureRelationship(User $customer): TenantCustomer;
}
