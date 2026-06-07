<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Observers;

use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Models\ContractAdditionalRequest;

class ContractAdditionalRequestObserver
{
    /**
     * Handle the ContractAdditionalRequest "creating" event.
     */
    public function creating(ContractAdditionalRequest $additionalRequest): void
    {
        if (Auth::guard('admin-api')->check()) {
            $additionalRequest->created_by = Auth::guard('admin-api')->id();
        }
    }

    /**
     * Handle the ContractAdditionalRequest "updating" event.
     */
    public function updating(ContractAdditionalRequest $additionalRequest): void
    {
        if (Auth::guard('admin-api')->check()) {
            $additionalRequest->updated_by = Auth::guard('admin-api')->id();
        }
    }
}
