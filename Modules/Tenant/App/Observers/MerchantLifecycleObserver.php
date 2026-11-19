<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Observers;

use Carbon\CarbonImmutable;
use Modules\Tenant\App\Contracts\MerchantLifecycleRepositoryInterface;
use Modules\Tenant\App\Events\MerchantScopeDeleted;
use Modules\Tenant\App\Events\MerchantScopeDeleting;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;

final readonly class MerchantLifecycleObserver
{
    public function __construct(private MerchantLifecycleRepositoryInterface $repository) {}

    public function created(Tenant|TenantSetting $model): void
    {
        $model instanceof Tenant ? $this->repository->created($model) : $this->repository->modeChanged($model);
    }

    public function updated(Tenant|TenantSetting $model): void
    {
        if ($model instanceof Tenant && $model->wasChanged('is_active')) {
            $this->repository->activeChanged($model);
        } elseif ($model instanceof TenantSetting && $model->wasChanged('vendor_marketplace_enabled')) {
            $this->repository->modeChanged($model);
        }
    }

    public function deleting(Tenant $tenant): void
    {
        $this->repository->deleting($tenant);
        event(new MerchantScopeDeleting((int) $tenant->id, CarbonImmutable::now('UTC')));
    }

    public function deleted(Tenant $tenant): void
    {
        $this->repository->deleted($tenant);
        event(new MerchantScopeDeleted((int) $tenant->id, CarbonImmutable::now('UTC')));
    }
}
