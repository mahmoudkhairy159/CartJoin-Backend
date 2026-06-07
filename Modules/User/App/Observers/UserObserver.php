<?php

declare(strict_types=1);

namespace Modules\User\App\Observers;

use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Models\TenantContract;
use Modules\User\App\Models\User;
use RuntimeException;

class UserObserver
{
    /**
     * Handle the User "creating" event.
     */
    public function creating(User $user): void
    {
        // Check if the current guard is admin-api and set created_by
        if (Auth::guard('admin-api')->check()) {
            $user->created_by = Auth::guard('admin-api')->id();
        }

        $this->assertOwnedContract($user);
    }

    /**
     * Handle the User "updating" event.
     */
    public function updating(User $user): void
    {
        // Check if the current guard is admin-api and set updated_by
        if (Auth::guard('admin-api')->check()) {
            $user->updated_by = Auth::guard('admin-api')->id();
        }

        $this->assertOwnedContract($user);
    }

    private function assertOwnedContract(User $user): void
    {
        if (! $user->tenant_contract_id || ! $user->tenant_id) {
            return;
        }

        $contractExists = TenantContract::query()
            ->where('id', (int) $user->tenant_contract_id)
            ->where('tenant_id', (int) $user->tenant_id)
            ->exists();

        if (! $contractExists) {
            throw new RuntimeException('The selected tenant contract does not belong to the provided tenant.');
        }
    }
}
