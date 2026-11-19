<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Observers;

use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleRepositoryInterface;
use Modules\Vendor\App\Models\TenantVendor;

/** Retains original association creation for service, import and trusted seeder producers alike. */
final readonly class MerchantWorkspaceLifecycleObserver
{
    public function __construct(private MerchantWorkspaceLifecycleRepositoryInterface $repository) {}

    public function created(TenantVendor $association): void
    {
        $this->repository->joined($association);
    }
}
