<?php

declare(strict_types=1);

namespace Modules\Auth\App\Repositories;

use Modules\Admin\App\Models\Admin;
use Modules\Auth\App\Contracts\LoginStateRepositoryInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

final class LoginStateRepository implements LoginStateRepositoryInterface
{
    public function recordSuccess(Admin|TenantAdmin|VendorAdmin|User $actor): void
    {
        $actor->last_login_at = now();
        $this->clearFailures($actor);
    }

    public function clearFailures(Admin|TenantAdmin|VendorAdmin|User $actor): void
    {
        $this->assertPersisted($actor);
        $actor->login_attempts = 0;
        $actor->last_failed_login_at = null;
        if (! $actor->save()) {
            throw new \RuntimeException('Login state was not saved.');
        }
    }

    public function recordFailure(Admin|TenantAdmin|VendorAdmin|User $actor): void
    {
        $this->assertPersisted($actor);
        // Keep the attempt count and the start of the lockout window in one write.
        if ($actor->increment('login_attempts', 1, ['last_failed_login_at' => now()]) !== 1) {
            throw new \RuntimeException('Failed login was not saved.');
        }
    }

    public function activeTenant(int $tenantId): bool
    {
        return Tenant::withoutActiveScope()->whereKey($tenantId)->where('is_active', 1)->whereNull('archived_at')->exists();
    }

    private function assertPersisted(Admin|TenantAdmin|VendorAdmin|User $actor): void
    {
        // Eloquent forwards increments on new models to an unconstrained builder.
        if (! $actor->exists || $actor->getKey() === null) {
            throw new \LogicException('Login state requires a persisted account.');
        }
    }
}
