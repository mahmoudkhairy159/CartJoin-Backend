<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts;

use Modules\Admin\App\Models\Admin;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

interface LoginStateRepositoryInterface
{
    public function recordSuccess(Admin|TenantAdmin|VendorAdmin|User $actor): void;

    public function clearFailures(Admin|TenantAdmin|VendorAdmin|User $actor): void;

    public function recordFailure(Admin|TenantAdmin|VendorAdmin|User $actor): void;

    public function activeTenant(int $tenantId): bool;
}
