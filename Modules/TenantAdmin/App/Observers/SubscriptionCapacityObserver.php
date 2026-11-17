<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Observers;

use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class SubscriptionCapacityObserver
{
    public function creating(TenantAdmin $admin): void
    {
        $this->check($admin);
    }

    public function updating(TenantAdmin $admin): void
    {
        if (((int) $admin->is_active === 1 && $admin->isDirty('is_active') && (int) $admin->getRawOriginal('is_active') !== 1)
            || ($admin->isDirty('deleted_by_user_at') && $admin->deleted_by_user_at === null)) {
            $this->check($admin);
        }
    }

    private function check(TenantAdmin $admin): void
    {
        if (app()->bound(EntitlementServiceInterface::class)) {
            app(EntitlementServiceInterface::class)->assertCapacity((int) $admin->tenant_id, 'staff', ((int) ($admin->is_active ?? 1) === 1) ? 1 : 0);
        }
    }
}
