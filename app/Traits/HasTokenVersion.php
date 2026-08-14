<?php

declare(strict_types=1);

namespace App\Traits;

/**
 * Shared JWT session-invalidation mechanism for actor models (Admin,
 * TenantAdmin, VendorAdmin, User). Every issued JWT carries the actor's
 * `token_version` as a custom claim; `Modules\Auth\App\Http\Middleware\EnsureTokenIsCurrent`
 * rejects any request whose claim no longer matches the persisted column.
 *
 * Bumping `token_version` therefore revokes every previously issued token
 * for that actor in one write, regardless of which module/controller
 * triggered the mutation — this is what makes block/deactivate/delete/
 * password-change/role-change effective immediately instead of only at
 * token expiry.
 */
trait HasTokenVersion
{
    protected static function bootHasTokenVersion(): void
    {
        static::updating(function ($model) {
            if ($model->isDirty($model->tokenVersionRevokingAttributes()) && ! $model->isDirty('token_version')) {
                $model->token_version = ((int) ($model->getOriginal('token_version') ?? 1)) + 1;
            }
        });
    }

    /**
     * Attributes whose change must invalidate all previously issued tokens.
     * Models may override to add guard-specific fields (e.g. role_id).
     */
    protected function tokenVersionRevokingAttributes(): array
    {
        return ['password', 'blocked', 'is_active', 'deleted_by_user_at'];
    }

    public function getJWTCustomClaims(): array
    {
        return ['tkv' => (int) ($this->token_version ?? 1)];
    }

    /**
     * Explicitly revoke every token issued for this actor (e.g. after an
     * event that isn't a plain attribute change, such as OTP-based reset
     * completing in the same request that also clears lockout counters).
     */
    public function revokeTokens(): void
    {
        $this->token_version = ((int) ($this->token_version ?? 1)) + 1;
        $this->saveQuietly();
    }
}
