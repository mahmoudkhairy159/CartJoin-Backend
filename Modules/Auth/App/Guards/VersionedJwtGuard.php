<?php

declare(strict_types=1);

namespace Modules\Auth\App\Guards;

use Modules\User\App\Contracts\CustomerSessionRepositoryInterface;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;

/**
 * Drop-in replacement for the package's "jwt" guard driver that additionally
 * rejects a token whose `tkv` (token_version) custom claim no longer matches
 * the actor's persisted `token_version` column.
 *
 * This is the single enforcement point for SEC-001 (issued JWTs surviving
 * account security changes): every actor model bumps `token_version` via
 * `App\Traits\HasTokenVersion` whenever a security-sensitive attribute
 * changes (password, blocked, is_active, deleted_by_user_at, role_id), and
 * every guard resolving a user through this class re-checks that stamp on
 * every request and refresh — regardless of which module/controller made
 * the change. Registered in `AuthServiceProvider::registerVersionedJwtGuard()`
 * and wired in as every guard's driver via `config/auth.php`.
 */
class VersionedJwtGuard extends JWTGuard
{
    public function user()
    {
        $user = parent::user();

        if ($user && ! $this->hasCurrentSession($user)) {
            $this->user = null;

            return null;
        }

        return $user;
    }

    private function hasCurrentSession(mixed $user): bool
    {
        if (! isset($user->token_version)) {
            return true;
        }

        try {
            $payload = $this->payload();
            $claimed = (int) ($payload->get('tkv') ?? 0);
        } catch (\Throwable) {
            return false;
        }

        if ($claimed !== (int) $user->token_version) {
            return false;
        }

        if ($user instanceof VendorAdmin && (! $user->is_active || $user->blocked
            || ! app(VendorWorkspaceReadInterface::class)->vendorActive((int) $user->vendor_id))) {
            return false;
        }

        $session = $payload->get('cjs');

        return ! ($user instanceof User) || $session === null
            || (is_string($session) && app(CustomerSessionRepositoryInterface::class)->active($user, $session));
    }
}
