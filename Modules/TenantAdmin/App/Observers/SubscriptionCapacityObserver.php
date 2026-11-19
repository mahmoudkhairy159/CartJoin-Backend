<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Observers;

use Illuminate\Support\Facades\DB;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class SubscriptionCapacityObserver
{
    public function creating(TenantAdmin $admin): void
    {
        if ($this->usesSeat($admin)) {
            $this->check($admin);
        }
    }

    public function updating(TenantAdmin $admin): void
    {
        if ($admin->isDirty('tenant_id')) {
            DB::table('tenants')->whereIn('id', [(int) $admin->getRawOriginal('tenant_id'), (int) $admin->tenant_id])
                ->orderBy('id')->lockForUpdate()->get();
        }
        if ($this->addsSeat($admin)) {
            $this->check($admin);
        }
    }

    public function created(TenantAdmin $admin): void
    {
        if ($this->usesSeat($admin)) {
            $this->queueQuotaWarnings($admin);
        }
    }

    public function updated(TenantAdmin $admin): void
    {
        if ($this->addsSeat($admin)) {
            $this->queueQuotaWarnings($admin);
        }
    }

    private function usesSeat(TenantAdmin $admin): bool
    {
        return (int) ($admin->is_active ?? 1) === 1 && $admin->deleted_by_user_at === null;
    }

    private function addsSeat(TenantAdmin $admin): bool
    {
        return $this->usesSeat($admin) && (
            (int) $admin->getRawOriginal('is_active') !== 1
            || $admin->getRawOriginal('deleted_by_user_at') !== null
            || (int) $admin->getRawOriginal('tenant_id') !== (int) $admin->tenant_id
        );
    }

    private function check(TenantAdmin $admin): void
    {
        if (app()->bound(EntitlementServiceInterface::class)) {
            app(EntitlementServiceInterface::class)->assertCapacity((int) $admin->tenant_id, 'staff');
        }
    }

    private function queueQuotaWarnings(TenantAdmin $admin): void
    {
        if (app()->bound(BillingNoticeServiceInterface::class)) {
            app(BillingNoticeServiceInterface::class)->queueQuotaWarnings((int) $admin->tenant_id, 'staff');
        }
    }
}
