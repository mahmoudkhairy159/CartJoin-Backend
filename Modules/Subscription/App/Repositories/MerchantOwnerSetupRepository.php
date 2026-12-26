<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupRepositoryInterface;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Models\MerchantOwnerSetup;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Prettus\Repository\Eloquent\BaseRepository;

final class MerchantOwnerSetupRepository extends BaseRepository implements MerchantOwnerSetupRepositoryInterface
{
    public function model(): string
    {
        return MerchantOwnerSetup::class;
    }

    public function findByApplication(MerchantApplication $application): ?MerchantOwnerSetup
    {
        return MerchantOwnerSetup::query()->where('tenant_id', $application->tenant_id)
            ->where('application_id', $application->id)->lockForUpdate()->first();
    }

    public function findByOwnedId(int $tenantId, int $setupId): ?MerchantOwnerSetup
    {
        return MerchantOwnerSetup::query()->where('tenant_id', $tenantId)->whereKey($setupId)->lockForUpdate()->first();
    }

    public function activeTenant(int $tenantId, bool $lock = false): ?Tenant
    {
        return Tenant::withoutActiveScope()->whereKey($tenantId)->where('is_active', 1)
            ->whereNull('archived_at')->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function owner(int $tenantId, string $phone, ?int $ownerId = null, bool $lock = false): ?TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->where('phone', $phone)
            ->when($ownerId !== null, fn (Builder $query) => $query->whereKey($ownerId))
            ->where('is_owner', 1)->where('is_active', 1)->where('blocked', 0)
            ->whereNull('deleted_by_user_at')->whereNull('last_login_at')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function deliveryPhone(MerchantOwnerSetup $setup): ?string
    {
        return MerchantApplication::query()->where('tenant_id', $setup->tenant_id)
            ->whereKey($setup->application_id)->value('phone');
    }
}
