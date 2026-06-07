<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Observers;

use Modules\Tenant\App\Models\Tenant;

class TenantObserver
{
    /**
     * Handle the Tenant "created" event.
     */
    public function created(Tenant $tenant): void
    {

    }
}
